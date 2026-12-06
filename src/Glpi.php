<?php
declare(strict_types=1);

namespace Teyit;

/**
 * GLPI REST API'den kullanıcıları ve profillerini okur; "GLPI" sistemi olarak eşitler.
 *
 *   'glpi' => [
 *       'enabled'     => true,
 *       'url'         => 'https://glpi.kurum.local/apirest.php',
 *       'app_token'   => '...',          // Kurulum → Genel → API → API istemcisi
 *       'user_token'  => '...',          // salt okunur bir GLPI kullanıcısının API anahtarı
 *       'verify_peer' => true,
 *       'app_name'    => 'GLPI',
 *       'privileged_profiles' => ['Super-Admin', 'Admin'],
 *   ],
 *
 * Her (kullanıcı, profil, varlık) üçlüsü bir yetkidir: "Technician (Root entity)".
 * Yalnızca okuma yapılır; GLPI'da hiçbir şey değiştirilmez.
 */
interface GlpiClient
{
    /** [['id','login','name','email','is_active'=>bool,'last_login'=>?string]] */
    public function users(): array;

    /** [['users_id','profile','entity']] */
    public function profiles(): array;
}

final class Glpi
{
    private static ?GlpiClient $client = null;

    public static function enabled(): bool
    {
        return (bool) Config::get('glpi.enabled', false);
    }

    public static function use(?GlpiClient $c): void
    {
        self::$client = $c;
    }

    public static function client(): GlpiClient
    {
        return self::$client ??= new GlpiHttp((array) Config::get('glpi', []));
    }

    /** GLPI verisini erişim satırlarına çevirir. */
    public static function rows(GlpiClient $c): array
    {
        $users = [];
        foreach ($c->users() as $u) {
            $users[(int) $u['id']] = $u;
        }
        $rows = [];
        foreach ($c->profiles() as $p) {
            $u = $users[(int) $p['users_id']] ?? null;
            if ($u === null || ($u['login'] ?? '') === '') {
                continue;
            }
            $rows[] = [
                'account' => $u['login'],
                'entitlement' => $p['profile'] . ($p['entity'] !== '' ? ' (' . $p['entity'] . ')' : ''),
                'person' => ($u['email'] ?? '') !== '' ? $u['email'] : $u['login'],
                'last_login' => $u['last_login'] ?? '',
                'status' => !empty($u['is_active']) ? 'active' : 'disabled',
            ];
        }
        return $rows;
    }

    public static function sync(bool $dryRun = false): array
    {
        $rows = self::rows(self::client());
        if ($rows === []) {
            throw new \RuntimeException("GLPI'dan hiç kullanıcı-profil kaydı gelmedi; API kullanıcısının okuma yetkisini kontrol edin. Hiçbir şey değiştirilmedi.");
        }
        $appName = (string) Config::get('glpi.app_name', 'GLPI');
        $priv = array_map('mb_strtolower', (array) Config::get('glpi.privileged_profiles', ['Super-Admin', 'Admin']));
        $app = Access::appByName($appName);
        $appId = $app ? (int) $app['id'] : Access::saveApp(null, ['name' => $appName, 'source' => 'glpi', 'criticality' => 'medium',
            'description' => 'GLPI kullanıcı profilleri (günlük eşitlenir).']);
        return Access::sync($appId, $rows, 'glpi', null, null, $dryRun, static function (string $ent) use ($priv) {
            $profile = mb_strtolower(trim(preg_replace('/\s*\(.*\)$/', '', $ent)));
            return in_array($profile, $priv, true);
        });
    }
}

/** GLPI REST API istemcisi (yalnızca okuma). curl eklentisi gerektirmez. */
final class GlpiHttp implements GlpiClient
{
    private ?string $session = null;

    public function __construct(private array $cfg)
    {
    }

    public function __destruct()
    {
        if ($this->session !== null) {
            try {
                $this->request('killSession');
            } catch (\Throwable) {
            }
        }
    }

    private function base(): string
    {
        $u = rtrim((string) ($this->cfg['url'] ?? ''), '/');
        if ($u === '') {
            throw new \RuntimeException('glpi.url tanımlı değil.');
        }
        if (!str_starts_with($u, 'https://') && empty($this->cfg['allow_http'])) {
            throw new \RuntimeException('GLPI adresi https:// ile başlamalı (API anahtarı düz metin gönderilmez).');
        }
        return $u;
    }

    /** @return array{0: mixed, 1: array} gövde ve başlıklar */
    private function request(string $path, array $query = []): array
    {
        $headers = ['Content-Type: application/json', 'App-Token: ' . (string) ($this->cfg['app_token'] ?? '')];
        if ($path === 'initSession') {
            $headers[] = 'Authorization: user_token ' . (string) ($this->cfg['user_token'] ?? '');
        } else {
            $headers[] = 'Session-Token: ' . $this->sessionToken();
        }
        $url = $this->base() . '/' . $path . ($query ? '?' . http_build_query($query) : '');
        $verify = (bool) ($this->cfg['verify_peer'] ?? true);
        $ctx = stream_context_create([
            'http' => ['method' => 'GET', 'header' => implode("\r\n", $headers), 'timeout' => 20, 'ignore_errors' => true],
            'ssl'  => ['verify_peer' => $verify, 'verify_peer_name' => $verify, 'cafile' => $this->cfg['ca_file'] ?? null],
        ]);
        $body = @file_get_contents($url, false, $ctx);
        $resp = $http_response_header ?? [];
        if ($body === false) {
            throw new \RuntimeException("GLPI'a bağlanılamadı: " . (error_get_last()['message'] ?? $url));
        }
        $code = preg_match('#^HTTP/\S+\s+(\d{3})#', $resp[0] ?? '', $m) ? (int) $m[1] : 0;
        $data = json_decode($body, true);
        if ($code >= 400) {
            $msg = is_array($data) ? implode(' ', array_map('strval', array_slice($data, 0, 2))) : substr($body, 0, 200);
            throw new \RuntimeException("GLPI $code: $msg");
        }
        return [$data, $resp];
    }

    private function sessionToken(): string
    {
        if ($this->session === null) {
            [$d] = $this->request('initSession');
            $this->session = (string) ($d['session_token'] ?? throw new \RuntimeException('GLPI oturum açmadı (session_token yok).'));
        }
        return $this->session;
    }

    /** Sayfalı liste: Content-Range başlığına göre tüm kayıtlar. */
    private function all(string $itemtype, array $query = []): array
    {
        $out = [];
        $start = 0;
        $page = 500;
        do {
            [$d, $h] = $this->request($itemtype, $query + ['range' => $start . '-' . ($start + $page - 1)]);
            $d = is_array($d) ? $d : [];
            array_push($out, ...$d);
            $total = 0;
            foreach ($h as $line) {
                if (preg_match('#^Content-Range:\s*\d+-\d+/(\d+)#i', $line, $m)) {
                    $total = (int) $m[1];
                }
            }
            $start += $page;
        } while ($d !== [] && $start < $total);
        return $out;
    }

    public function users(): array
    {
        $emails = [];
        foreach ($this->all('UserEmail') as $e) {
            $uid = (int) ($e['users_id'] ?? 0);
            if (!isset($emails[$uid]) || !empty($e['is_default'])) {
                $emails[$uid] = (string) ($e['email'] ?? '');
            }
        }
        $out = [];
        foreach ($this->all('User', ['is_deleted' => 0]) as $u) {
            $id = (int) $u['id'];
            $out[] = [
                'id' => $id, 'login' => (string) ($u['name'] ?? ''),
                'name' => trim(($u['firstname'] ?? '') . ' ' . ($u['realname'] ?? '')),
                'email' => $emails[$id] ?? '', 'is_active' => (int) ($u['is_active'] ?? 0) === 1,
                'last_login' => $u['last_login'] ?? null,
            ];
        }
        return $out;
    }

    public function profiles(): array
    {
        $profiles = [];
        foreach ($this->all('Profile') as $p) {
            $profiles[(int) $p['id']] = (string) $p['name'];
        }
        $entities = [];
        foreach ($this->all('Entity') as $e) {
            $entities[(int) $e['id']] = (string) ($e['completename'] ?? $e['name'] ?? '');
        }
        $out = [];
        foreach ($this->all('Profile_User') as $pu) {
            $out[] = [
                'users_id' => (int) $pu['users_id'],
                'profile' => $profiles[(int) $pu['profiles_id']] ?? ('Profil #' . $pu['profiles_id']),
                'entity' => $entities[(int) $pu['entities_id']] ?? '',
            ];
        }
        return $out;
    }
}

/** Testler ve demo için. */
final class FakeGlpi implements GlpiClient
{
    public function __construct(private array $users, private array $profiles)
    {
    }

    public function users(): array
    {
        return $this->users;
    }

    public function profiles(): array
    {
        return $this->profiles;
    }
}
