<?php
declare(strict_types=1);

namespace Teyit;

/**
 * Sistemler, yetkiler ve hesaplar.
 *
 * Bir sistemin erişim listesi her yüklemede BÜTÜN olarak gelir: dosyada (ya da
 * dizinde / GLPI'da) olmayan erişim kaldırılmış sayılır. Gözden geçirmede
 * "kaldırılsın" denen bir erişimin gerçekten kaldırıldığı da böyle doğrulanır.
 *
 * Satır biçimi: account, entitlement, person (kullanıcı adı / e-posta / sicil),
 * last_login, status (active|disabled), privileged (yeni yetki için ipucu).
 */
final class Access
{
    public const CSV_COLUMNS = [
        'account'     => ['hesap', 'hesap_adi', 'hesap adı', 'kullanici_adi', 'kullanıcı adı', 'kullanici adi', 'account', 'username', 'login', 'user'],
        'entitlement' => ['yetki', 'rol', 'role', 'grup', 'group', 'profil', 'profile', 'entitlement', 'permission', 'yetki_adi'],
        'person'      => ['kisi', 'kişi', 'eposta', 'e-posta', 'email', 'mail', 'sicil', 'person', 'owner', 'sahibi'],
        'last_login'  => ['son_giris', 'son giriş', 'son_giriş', 'last_login', 'lastlogon', 'last logon', 'lastlogin'],
        'status'      => ['durum', 'status', 'hesap_durumu', 'enabled', 'aktif'],
        'privileged'  => ['ayricalikli', 'ayrıcalıklı', 'yonetici_yetkisi', 'privileged', 'admin'],
    ];

    // ---------------------------------------------------------------- Sistemler

    public static function app(int $id): ?array
    {
        return Db::one('SELECT a.*, u.name AS owner_name, u.email AS owner_email FROM apps a LEFT JOIN users u ON u.id = a.owner_user_id WHERE a.id = ?', [$id]);
    }

    public static function appByName(string $name): ?array
    {
        return Db::one('SELECT * FROM apps WHERE name = ?', [$name]);
    }

    public static function apps(bool $activeOnly = false): array
    {
        return Db::all(
            'SELECT a.*, u.name AS owner_name,
                    (SELECT COUNT(*) FROM accounts c WHERE c.app_id = a.id AND c.removed_at IS NULL) AS access_n,
                    (SELECT COUNT(DISTINCT c.account_name) FROM accounts c WHERE c.app_id = a.id AND c.removed_at IS NULL) AS account_n,
                    (SELECT COUNT(DISTINCT c.account_name) FROM accounts c WHERE c.app_id = a.id AND c.removed_at IS NULL AND c.person_id IS NULL) AS orphan_n,
                    (SELECT COUNT(*) FROM accounts c JOIN entitlements e ON e.id = c.entitlement_id
                      WHERE c.app_id = a.id AND c.removed_at IS NULL AND e.is_privileged = 1) AS priv_n
               FROM apps a LEFT JOIN users u ON u.id = a.owner_user_id'
            . ($activeOnly ? ' WHERE a.is_active = 1' : '') . ' ORDER BY a.is_active DESC, a.name');
    }

    public static function saveApp(?int $id, array $v): int
    {
        $name = str_or_null($v['name'] ?? null, 120) ?? throw new \DomainException('Sistem adını yazın.');
        $crit = isset(Teyit::CRITICALITY[$v['criticality'] ?? '']) ? $v['criticality'] : 'medium';
        $source = isset(Teyit::SOURCES[$v['source'] ?? '']) ? $v['source'] : 'csv';
        $owner = id_or_null($v['owner_user_id'] ?? null);
        $dormant = ($v['dormant_days'] ?? '') === '' ? null : (int) $v['dormant_days'];
        if ($dormant !== null && ($dormant < 7 || $dormant > 730)) {
            throw new \DomainException('Kullanılmıyor eşiği 7–730 gün arasında olmalı.');
        }
        if ($owner !== null && !Db::value('SELECT 1 FROM users WHERE id = ? AND is_active = 1', [$owner])) {
            throw new \DomainException('Sistem sahibi etkin bir kullanıcı olmalı.');
        }
        $desc = str_or_null($v['description'] ?? null, 500);
        if ($id === null) {
            $id = Db::insert('INSERT INTO apps (name, description, owner_user_id, criticality, source, dormant_days) VALUES (?, ?, ?, ?, ?, ?)',
                [$name, $desc, $owner, $crit, $source, $dormant]);
            Audit::log('app.create', 'app', (string) $id, ['name' => $name, 'source' => $source]);
        } else {
            Db::exec('UPDATE apps SET name = ?, description = ?, owner_user_id = ?, criticality = ?, source = ?, dormant_days = ?, is_active = ? WHERE id = ?',
                [$name, $desc, $owner, $crit, $source, $dormant, ($v['is_active'] ?? '1') === '1' ? 1 : 0, $id]);
            Audit::log('app.update', 'app', (string) $id, ['name' => $name, 'owner' => $owner]);
        }
        return $id;
    }

    public static function entitlements(int $appId): array
    {
        return Db::all(
            'SELECT e.*, (SELECT COUNT(*) FROM accounts a WHERE a.entitlement_id = e.id AND a.removed_at IS NULL) AS holder_n
               FROM entitlements e WHERE e.app_id = ? ORDER BY e.is_privileged DESC, e.name', [$appId]);
    }

    public static function setPrivileged(int $entId, bool $on, ?string $desc = null): void
    {
        $e = Db::one('SELECT * FROM entitlements WHERE id = ?', [$entId]) ?? throw new \DomainException('Yetki bulunamadı.');
        Db::exec('UPDATE entitlements SET is_privileged = ?, description = COALESCE(?, description) WHERE id = ?', [(int) $on, $desc, $entId]);
        if ((int) $e['is_privileged'] !== (int) $on) {
            Audit::log('entitlement.privileged', 'entitlement', (string) $entId, ['name' => $e['name'], 'privileged' => $on]);
        }
    }

    /** Bir sistemin güncel erişimleri (kişi bilgisiyle). */
    public static function current(array $f = []): array
    {
        $where = ['c.removed_at IS NULL'];
        $args = [];
        if (isset($f['app_id'])) {
            $where[] = 'c.app_id = ?';
            $args[] = (int) $f['app_id'];
        }
        if (isset($f['person_id'])) {
            $where[] = 'c.person_id = ?';
            $args[] = (int) $f['person_id'];
        }
        if (($f['q'] ?? '') !== '') {
            $where[] = '(c.account_name LIKE ? OR p.name LIKE ? OR e.name LIKE ?)';
            $q = '%' . $f['q'] . '%';
            array_push($args, $q, $q, $q);
        }
        $flag = $f['flag'] ?? '';
        if ($flag === 'orphan') {
            $where[] = 'c.person_id IS NULL';
        } elseif ($flag === 'leaver') {
            $where[] = "p.status <> 'active' AND c.account_status = 'active'";
        } elseif ($flag === 'privileged') {
            $where[] = 'e.is_privileged = 1';
        } elseif ($flag === 'dormant') {
            $where[] = "c.last_login_at IS NOT NULL AND c.last_login_at < NOW() - INTERVAL COALESCE(ap.dormant_days, ?) DAY";
            $args[] = Teyit::dormantDays(null);
        }
        return Db::all(
            'SELECT c.*, e.name AS entitlement, e.is_privileged, ap.name AS app_name, ap.dormant_days,
                    p.name AS person_name, p.status AS person_status, p.department, p.email AS person_email
               FROM accounts c JOIN entitlements e ON e.id = c.entitlement_id JOIN apps ap ON ap.id = c.app_id
               LEFT JOIN people p ON p.id = c.person_id
              WHERE ' . implode(' AND ', $where) . ' ORDER BY ap.name, c.account_name, e.name LIMIT 5000', $args);
    }

    /** Hesap uzun süredir kullanılmıyor mu? Son giriş bilinmiyorsa hayır. */
    public static function isDormant(?string $lastLogin, ?int $appDormant): bool
    {
        return $lastLogin !== null && strtotime($lastLogin) < strtotime('-' . Teyit::dormantDays($appDormant) . ' days');
    }

    // ---------------------------------------------------------------- İçe aktarma

    public static function fromCsv(array $rows): array
    {
        if ($rows === []) {
            throw new \DomainException('Dosyada başlık satırından sonra kayıt yok.');
        }
        $map = People::columnMap(array_keys($rows[0]), self::CSV_COLUMNS);
        if (!isset($map['account'], $map['entitlement'])) {
            throw new \DomainException('Erişim dosyasında en az "hesap" ve "yetki" sütunu olmalı. Bulunan sütunlar: ' . implode(', ', array_keys($rows[0])));
        }
        $out = [];
        foreach ($rows as $i => $r) {
            $acc = trim((string) ($r[$map['account']] ?? ''));
            $ents = trim((string) ($r[$map['entitlement']] ?? ''));
            if ($acc === '' && $ents === '') {
                continue;
            }
            if ($acc === '' || $ents === '') {
                throw new \DomainException('Satır ' . ($i + 2) . ': hesap ve yetki boş olamaz.');
            }
            $last = isset($map['last_login']) ? trim((string) $r[$map['last_login']]) : '';
            if ($last !== '' && Teyit::parseDate($last) === null) {
                throw new \DomainException('Satır ' . ($i + 2) . ": son giriş tarihi okunamadı: $last (GG.AA.YYYY ya da YYYY-AA-GG)");
            }
            // Bir hücrede birden çok yetki "|" ile ayrılabilir.
            foreach (array_filter(array_map('trim', explode('|', $ents))) as $ent) {
                $out[] = [
                    'account' => $acc, 'entitlement' => $ent,
                    'person' => isset($map['person']) ? trim((string) $r[$map['person']]) : '',
                    'last_login' => $last,
                    'status' => isset($map['status']) && Teyit::personStatus($r[$map['status']]) !== 'active' ? 'disabled' : 'active',
                    'privileged' => isset($map['privileged']) && Teyit::yes($r[$map['privileged']]),
                ];
            }
        }
        return $out;
    }

    /**
     * Bir sistemin erişim listesini eşitler. Dönüş: özet. $dryRun: geri alır.
     * $privileged: yeni yetkilerin adına bakarak ayrıcalıklı sayılıp sayılmayacağına
     * karar veren işlev (dizin ve GLPI için yapılandırmadan gelir).
     */
    public static function sync(int $appId, array $rows, string $source, ?string $fileName = null, ?string $sha = null, bool $dryRun = false, ?callable $privileged = null): array
    {
        try {
            return Db::tx(static function () use ($appId, $rows, $source, $fileName, $sha, $dryRun, $privileged) {
                $r = self::apply($appId, $rows, $source, $fileName, $sha, $privileged);
                if ($dryRun) {
                    throw new Preview($r);
                }
                return $r;
            });
        } catch (Preview $p) {
            return $p->result;
        }
    }

    private static function apply(int $appId, array $rows, string $source, ?string $fileName, ?string $sha, ?callable $privileged): array
    {
        $app = Db::one('SELECT * FROM apps WHERE id = ? FOR UPDATE', [$appId]) ?? throw new \DomainException('Sistem bulunamadı.');
        if ($sha !== null && ($dup = Db::value("SELECT code FROM imports WHERE app_id = ? AND file_sha256 = ?", [$appId, $sha]))) {
            throw new \DomainException("Bu dosya bu sistem için daha önce yüklendi: $dup");
        }
        if ($rows === []) {
            throw new \DomainException('Liste boş. Boş liste tüm erişimleri kaldırılmış sayardı; yükleme yapılmadı.');
        }
        $code = Seq::next('ERS');
        $importId = Db::insert('INSERT INTO imports (code, kind, app_id, source, file_name, file_sha256, row_count, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$code, 'access', $appId, $source, $fileName, $sha, count($rows), Auth::id()]);

        $ents = [];
        foreach (Db::all('SELECT id, name FROM entitlements WHERE app_id = ?', [$appId]) as $e) {
            $ents[mb_strtolower($e['name'])] = (int) $e['id'];
        }
        $existing = [];
        foreach (Db::all('SELECT * FROM accounts WHERE app_id = ?', [$appId]) as $a) {
            $existing[mb_strtolower($a['account_name']) . "\0" . $a['entitlement_id']] = $a;
        }
        $idx = People::index(Db::all('SELECT id, username, email, employee_no, external_id FROM people'));

        $seen = [];
        $added = $readded = $changed = 0;
        $newEnts = [];
        $addedList = [];
        foreach ($rows as $row) {
            $entName = mb_substr(trim((string) $row['entitlement']), 0, 255);
            $acc = mb_substr(trim((string) $row['account']), 0, 190);
            $ek = mb_strtolower($entName);
            if (!isset($ents[$ek])) {
                $priv = !empty($row['privileged']) || ($privileged !== null && $privileged($entName));
                $ents[$ek] = Db::insert('INSERT INTO entitlements (app_id, name, is_privileged) VALUES (?, ?, ?)', [$appId, $entName, (int) $priv]);
                $newEnts[] = $entName . ($priv ? ' (ayrıcalıklı)' : '');
            }
            $entId = $ents[$ek];
            $key = mb_strtolower($acc) . "\0" . $entId;
            if (isset($seen[$key])) {
                continue; // aynı satır iki kez
            }
            $seen[$key] = true;
            $ref = trim((string) ($row['person'] ?? ''));
            $person = People::find($idx, $ref ?: null, $ref ?: $acc, Teyit::norm($ref ?: $acc), $ref ?: null);
            $pid = $person ? (int) $person['id'] : null;
            $status = ($row['status'] ?? 'active') === 'disabled' ? 'disabled' : 'active';
            $last = Teyit::parseDate($row['last_login'] ?? null);
            $old = $existing[$key] ?? null;
            if ($old === null) {
                Db::insert('INSERT INTO accounts (app_id, entitlement_id, account_name, person_id, person_ref, account_status, last_login_at, last_import_id)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [$appId, $entId, $acc, $pid, str_or_null($ref, 190), $status, $last, $importId]);
                $added++;
                if (count($addedList) < 50) {
                    $addedList[] = "$acc → $entName";
                }
            } else {
                $wasRemoved = $old['removed_at'] !== null;
                $diff = $wasRemoved || (int) ($old['person_id'] ?? 0) !== (int) $pid || $old['account_status'] !== $status
                    || ($last !== null && $old['last_login_at'] !== $last);
                Db::exec('UPDATE accounts SET person_id = ?, person_ref = ?, account_status = ?, last_login_at = COALESCE(?, last_login_at),
                                 last_seen_at = NOW(), removed_at = NULL, last_import_id = ? WHERE id = ?',
                    [$pid, str_or_null($ref, 190), $status, $last, $importId, $old['id']]);
                if ($wasRemoved) {
                    $readded++;
                    if (count($addedList) < 50) {
                        $addedList[] = "$acc → $entName (yeniden)";
                    }
                } elseif ($diff) {
                    $changed++;
                }
            }
        }

        // Listede olmayan erişimler kaldırılmış sayılır.
        $removed = 0;
        $removedList = [];
        foreach ($existing as $key => $a) {
            if ($a['removed_at'] === null && !isset($seen[$key])) {
                Db::exec('UPDATE accounts SET removed_at = NOW() WHERE id = ?', [$a['id']]);
                $removed++;
                if (count($removedList) < 50) {
                    $removedList[] = $a['account_name'];
                }
            }
        }

        // "Kaldırılsın" denip erişimi artık görünmeyen kalemler doğrulanır.
        $verified = Db::exec(
            "UPDATE review_items i JOIN accounts c ON c.id = i.account_id
                SET i.remediation = 'verified', i.remediated_at = NOW(),
                    i.remediation_note = CONCAT_WS(' · ', i.remediation_note, ?)
              WHERE i.app_id = ? AND i.remediation IN ('open','done_manual') AND c.removed_at IS NOT NULL",
            ["$code yüklemesinde erişim görülmedi", $appId]);

        $unmatched = (int) Db::value('SELECT COUNT(DISTINCT account_name) FROM accounts WHERE app_id = ? AND removed_at IS NULL AND person_id IS NULL', [$appId]);
        Db::exec('UPDATE imports SET added = ?, removed = ?, changed = ?, unmatched = ?, verified = ? WHERE id = ?',
            [$added + $readded, $removed, $changed, $unmatched, $verified, $importId]);
        Db::exec('UPDATE apps SET last_import_at = NOW() WHERE id = ?', [$appId]);
        Audit::log('access.import', 'import', $code, ['app' => $app['name'], 'source' => $source, 'file' => $fileName,
            'rows' => count($rows), 'added' => $added + $readded, 'removed' => $removed, 'verified' => $verified]);

        return [
            'code' => $code, 'app' => $app['name'], 'rows' => count($rows), 'accounts' => count(array_unique(array_map(static fn ($k) => strtok($k, "\0"), array_keys($seen)))),
            'added' => $added + $readded, 'removed' => $removed, 'changed' => $changed, 'unmatched' => $unmatched, 'verified' => $verified,
            'new_entitlements' => $newEnts, 'added_list' => $addedList, 'removed_list' => $removedList,
            'pending_revocations' => (int) Db::value("SELECT COUNT(*) FROM review_items WHERE app_id = ? AND remediation IN ('open','done_manual')", [$appId]),
        ];
    }

    /** Kişi listesi değişince hesapları yeniden eşleştirir. Dönüş: sahibi değişen hesap sayısı. */
    public static function relinkPeople(): int
    {
        $idx = People::index(Db::all('SELECT id, username, email, employee_no, external_id FROM people'));
        $n = 0;
        foreach (Db::all('SELECT id, account_name, person_ref, person_id FROM accounts WHERE removed_at IS NULL') as $a) {
            $ref = (string) ($a['person_ref'] ?? '');
            $p = People::find($idx, $ref ?: null, $ref ?: $a['account_name'], Teyit::norm($ref ?: $a['account_name']), $ref ?: null);
            $pid = $p ? (int) $p['id'] : null;
            if ($pid !== ($a['person_id'] === null ? null : (int) $a['person_id'])) {
                Db::exec('UPDATE accounts SET person_id = ? WHERE id = ?', [$pid, $a['id']]);
                $n++;
            }
        }
        return $n;
    }

    /** Hesabı elle bir kişiye bağlar (sahipsiz hesaplar için). Tüm yetki satırlarına uygulanır. */
    public static function linkAccount(int $appId, string $account, ?int $personId): int
    {
        $person = $personId ? People::get($personId) ?? throw new \DomainException('Kişi bulunamadı.') : null;
        $ref = $person ? ($person['username'] ?? $person['email']) : null;
        $n = Db::exec('UPDATE accounts SET person_id = ?, person_ref = ? WHERE app_id = ? AND account_name = ?', [$personId, $ref, $appId, $account]);
        Audit::log('account.link', 'app', (string) $appId, ['account' => $account, 'person' => $person['name'] ?? null]);
        return $n;
    }

    public static function imports(?int $appId = null, int $limit = 20): array
    {
        return Db::all(
            'SELECT i.*, u.name AS user_name, a.name AS app_name FROM imports i LEFT JOIN users u ON u.id = i.created_by LEFT JOIN apps a ON a.id = i.app_id
              WHERE ' . ($appId === null ? '1=1' : 'i.app_id = ' . $appId) . ' ORDER BY i.id DESC LIMIT ' . $limit);
    }
}
