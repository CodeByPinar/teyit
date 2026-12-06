<?php
declare(strict_types=1);

namespace Teyit;

/**
 * E-posta bildirimleri. Gönderim kapalıysa (mail.transport = off) her ileti
 * "atlandı" olarak kaydedilir; uygulama e-postasız da çalışır.
 */
final class Notify
{
    /** Kampanya açıldı: her gözden geçirene kalem sayısı ve bağlantı. $created: yeni açılan hesaplar (davet belirteçleriyle). */
    public static function campaignOpened(int $campaignId, array $created = []): array
    {
        $c = Campaigns::get($campaignId) ?? throw new \DomainException('Kampanya bulunamadı.');
        $invites = [];
        foreach ($created as $u) {
            if (!empty($u['invite'])) {
                $invites[(int) $u['id']] = $u['invite'];
            }
        }
        $sent = ['sent' => 0, 'failed' => 0, 'skipped' => 0];
        foreach (self::pendingByReviewer($campaignId) as $r) {
            $body = "Merhaba {$r['name']},\n\n"
                . "\"{$c['name']}\" kapsamında sizin gözden geçirmeniz gereken {$r['pending']} erişim var.\n"
                . ($r['risky'] ? "Bunların {$r['risky']} tanesi riskli işaretli (ayrılan kişi, sahipsiz hesap, ayrıcalıklı yetki gibi).\n" : '')
                . "Son gün: " . fmt_date($c['due_on']) . "\n\n"
                . "Her erişim için \"Kalsın\" ya da \"Kaldırılsın\" demeniz yeterli. Emin olmadığınız erişimi kaldırılsın olarak işaretleyin; gerekirse yeniden verilir.\n\n"
                . self::loginText((int) $r['id'], $r['auth_source'], $invites[(int) $r['id']] ?? null)
                . "\nGözden geçirmeleriniz: " . self::url('/reviews') . "\n";
            $sent[self::send('campaign_open', $r, $campaignId, "Erişim gözden geçirme: {$r['pending']} kalem, son gün " . fmt_date($c['due_on']), $body)]++;
        }
        return $sent;
    }

    /**
     * Günlük hatırlatma. Son güne reminder_days kadar kala ve son gün geçtikten
     * sonra üç günde bir, bekleyen kalemi olan gözden geçirene gider. Aynı gün ikinci kez gitmez.
     */
    public static function reminders(): array
    {
        $days = array_filter(array_map('intval', explode(',', setting('reminder_days', '7,3,1'))), static fn ($d) => $d >= 0);
        $sent = ['sent' => 0, 'failed' => 0, 'skipped' => 0];
        foreach (Db::all("SELECT id, code, name, due_on FROM campaigns WHERE status = 'active'") as $c) {
            $left = days_until($c['due_on']);
            $overdue = $left < 0;
            if (!$overdue && !in_array($left, $days, true) && $left !== 0) {
                continue;
            }
            if ($overdue && (-$left) % 3 !== 1) {
                continue; // son günden 1, 4, 7… gün sonra
            }
            foreach (self::pendingByReviewer((int) $c['id']) as $r) {
                if (Db::value('SELECT 1 FROM mail_log WHERE kind = ? AND user_id = ? AND campaign_id = ? AND sent_on = CURDATE()', ['reminder', $r['id'], $c['id']])) {
                    continue;
                }
                $when = $overdue ? 'Son gün ' . (-$left) . ' gün önce geçti.' : ($left === 0 ? 'Bugün son gün.' : "Son güne $left gün kaldı (" . fmt_date($c['due_on']) . ').');
                $body = "Merhaba {$r['name']},\n\n\"{$c['name']}\" kampanyasında karar bekleyen {$r['pending']} erişim var. $when\n\n"
                    . self::loginText((int) $r['id'], $r['auth_source'], null)
                    . "\nGözden geçirmeleriniz: " . self::url('/reviews') . "\n";
                $subject = ($overdue ? 'Gecikti: ' : 'Hatırlatma: ') . "{$r['pending']} erişim kararınızı bekliyor";
                $sent[self::send('reminder', $r, (int) $c['id'], $subject, $body)]++;
            }
        }
        return $sent;
    }

    /** Kampanya kapandı: sistem sahiplerine kaldırılacak erişimlerin listesi. */
    public static function removals(int $campaignId): array
    {
        $c = Campaigns::get($campaignId) ?? throw new \DomainException('Kampanya bulunamadı.');
        $rows = Db::all(
            "SELECT i.app_name, i.account_name, i.entitlement_name, i.person_name, a.owner_user_id, u.name, u.email, u.auth_source, u.id
               FROM review_items i JOIN apps a ON a.id = i.app_id JOIN users u ON u.id = a.owner_user_id AND u.is_active = 1
              WHERE i.campaign_id = ? AND i.remediation = 'open' ORDER BY u.id, i.app_name, i.account_name", [$campaignId]);
        $by = [];
        foreach ($rows as $r) {
            $by[(int) $r['id']]['user'] = $r;
            $by[(int) $r['id']]['lines'][] = "- {$r['app_name']}: {$r['account_name']} → {$r['entitlement_name']}" . ($r['person_name'] ? " ({$r['person_name']})" : '');
        }
        $sent = ['sent' => 0, 'failed' => 0, 'skipped' => 0];
        foreach ($by as $x) {
            $u = $x['user'];
            $body = "Merhaba {$u['name']},\n\n\"{$c['name']}\" kampanyasında sahibi olduğunuz sistemlerde şu erişimlerin kaldırılmasına karar verildi:\n\n"
                . implode("\n", array_slice($x['lines'], 0, 200)) . (count($x['lines']) > 200 ? "\n… ve " . (count($x['lines']) - 200) . ' tane daha' : '')
                . "\n\nKaldırdıktan sonra sistemin güncel erişim listesini Teyit'e yükleyin; kaldırma böyle doğrulanır.\n"
                . "Liste: " . self::url('/remediation') . "\n";
            $sent[self::send('removal', $u, $campaignId, count($x['lines']) . ' erişimin kaldırılması gerekiyor', $body)]++;
        }
        return $sent;
    }

    /** Tek bir kullanıcıya yeni parola belirleme bağlantısı. */
    public static function invite(array $user, string $token): string
    {
        $body = "Merhaba {$user['name']},\n\nTeyit'te sizin için bir hesap açıldı. Parolanızı belirlemek için aşağıdaki bağlantıyı açın ("
            . Users::INVITE_DAYS . " gün geçerli, tek kullanımlık):\n\n" . self::url('/set-password/' . $token) . "\n\n"
            . "Bu e-postayı beklemiyorsanız bilgi işlem birimine haber verin.\n";
        return self::send('invite', $user, null, 'Teyit hesabınız', $body);
    }

    private static function loginText(int $userId, ?string $authSource, ?string $invite): string
    {
        if ($invite !== null) {
            return "Teyit'e ilk kez giriyorsunuz. Parolanızı belirlemek için bu bağlantıyı açın (" . Users::INVITE_DAYS . " gün geçerli, tek kullanımlık):\n"
                . self::url('/set-password/' . $invite) . "\n";
        }
        return $authSource === 'ldap' ? "Girişte kurum kullanıcı adınızı ve parolanızı kullanın.\n" : '';
    }

    private static function pendingByReviewer(int $campaignId): array
    {
        return Db::all(
            "SELECT u.id, u.name, u.email, u.auth_source, COUNT(*) AS pending,
                    SUM(i.flags <> '' AND i.flags <> 'new') AS risky
               FROM review_items i JOIN users u ON u.id = i.reviewer_user_id AND u.is_active = 1
              WHERE i.campaign_id = ? AND i.decision = 'pending' GROUP BY u.id, u.name, u.email, u.auth_source", [$campaignId]);
    }

    /** Gönderir ve kaydeder. Dönüş: sent | failed | skipped. */
    private static function send(string $kind, array $user, ?int $campaignId, string $subject, string $body): string
    {
        $body .= "\n--\nTeyit · " . setting('org_name') . "\nBu ileti otomatik gönderildi.\n";
        $status = 'sent';
        $err = null;
        if (Mailer::transport() === 'off') {
            $status = 'skipped';
        } else {
            try {
                Mailer::send($user['email'], $subject, $body);
            } catch (\Throwable $e) {
                $status = 'failed';
                $err = mb_substr($e->getMessage(), 0, 500);
                error_log('[teyit] e-posta gönderilemedi: ' . $e->getMessage());
            }
        }
        Db::insert('INSERT INTO mail_log (kind, recipient, user_id, campaign_id, subject, status, error, sent_on) VALUES (?, ?, ?, ?, ?, ?, ?, CURDATE())',
            [$kind, $user['email'], $user['id'] ?? null, $campaignId, mb_substr($subject, 0, 255), $status, $err]);
        return $status;
    }

    public static function url(string $path): string
    {
        $base = rtrim((string) Config::get('base_url', ''), '/');
        return ($base !== '' ? $base : 'https://' . (gethostname() ?: 'localhost')) . $path;
    }
}
