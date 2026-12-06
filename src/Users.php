<?php
declare(strict_types=1);

namespace Teyit;

/**
 * Kullanıcı hesapları ve parola belirleme bağlantıları.
 *
 * Gözden geçirenler (yöneticiler) çoğunlukla Teyit'e hiç girmemiş kişilerdir.
 * Kampanya açılırken hesapları otomatik açılır:
 *  - Dizin girişi açıksa ve kişi dizinden geldiyse: dizin parolasıyla girer.
 *  - Değilse: e-postayla tek kullanımlık "parola belirle" bağlantısı gider.
 * Parola asla e-postayla gönderilmez.
 */
final class Users
{
    public const INVITE_DAYS = 7;

    public static function ensureReviewer(array $person): array
    {
        $email = Teyit::norm($person['email'] ?? '');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \DomainException("{$person['name']} için geçerli e-posta yok; gözden geçiren hesabı açılamadı.");
        }
        $u = Db::one('SELECT * FROM users WHERE email = ?', [$email]);
        if ($u !== null) {
            if ((int) $u['is_active'] !== 1) {
                throw new \DomainException("{$person['name']} kullanıcısı pasif; gözden geçiren olamaz. Kullanıcılar sayfasından etkinleştirin ya da kalemleri başkasına atayın.");
            }
            return $u + ['invite' => null];
        }
        $ldap = Ldap::enabled() && ($person['source'] ?? Db::value('SELECT source FROM people WHERE id = ?', [$person['id'] ?? 0])) === 'ldap';
        $id = Db::insert('INSERT INTO users (email, name, role, password_hash, auth_source) VALUES (?, ?, ?, ?, ?)',
            [$email, mb_substr($person['name'], 0, 120), 'reviewer', password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT), $ldap ? 'ldap' : 'local']);
        Audit::log('user.create', 'user', (string) $id, ['email' => $email, 'role' => 'reviewer', 'auth' => $ldap ? 'ldap' : 'local', 'reason' => 'campaign']);
        $token = $ldap ? null : self::invite($id);
        return Db::one('SELECT * FROM users WHERE id = ?', [$id]) + ['invite' => $token];
    }

    /** Tek kullanımlık parola belirleme bağlantısı üretir; belirteci döndürür (yalnızca özeti saklanır). */
    public static function invite(int $userId): string
    {
        $token = bin2hex(random_bytes(24));
        Db::exec('UPDATE invites SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL', [$userId]); // eskileri geçersiz kıl
        Db::insert('INSERT INTO invites (user_id, token_hash, expires_at, created_by) VALUES (?, ?, NOW() + INTERVAL ' . self::INVITE_DAYS . ' DAY, ?)',
            [$userId, hash('sha256', $token), Auth::id()]);
        Audit::log('user.invite', 'user', (string) $userId);
        return $token;
    }

    /** Geçerli bağlantının kullanıcısı; yoksa null. */
    public static function inviteUser(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{48}$/', $token)) {
            return null;
        }
        return Db::one(
            'SELECT u.id, u.name, u.email, i.id AS invite_id FROM invites i JOIN users u ON u.id = i.user_id
              WHERE i.token_hash = ? AND i.used_at IS NULL AND i.expires_at > NOW() AND u.is_active = 1 AND u.auth_source = \'local\'',
            [hash('sha256', $token)]);
    }

    public static function acceptInvite(string $token, string $pass, string $confirm): array
    {
        $u = self::inviteUser($token) ?? throw new \DomainException('Bağlantının süresi dolmuş ya da daha önce kullanılmış. Yöneticinizden yeni bağlantı isteyin.');
        if (mb_strlen($pass) < 12) {
            throw new \DomainException('Parola en az 12 karakter olmalı.');
        }
        if ($pass !== $confirm) {
            throw new \DomainException('Parolalar eşleşmiyor.');
        }
        Db::tx(static function () use ($u, $pass) {
            Db::exec('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($pass, PASSWORD_DEFAULT), $u['id']]);
            Db::exec('UPDATE invites SET used_at = NOW() WHERE id = ?', [$u['invite_id']]);
        });
        Audit::log('user.invite_accepted', 'user', (string) $u['id']);
        return $u;
    }

    public static function inviteUrl(string $token): string
    {
        return rtrim((string) Config::get('base_url', ''), '/') . '/set-password/' . $token;
    }
}
