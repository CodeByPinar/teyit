<?php
declare(strict_types=1);

use Teyit\Audit;
use Teyit\Auth;
use Teyit\Db;
use Teyit\HttpError;
use Teyit\Ldap;
use Teyit\Notify;
use Teyit\Stats;
use Teyit\Totp;
use Teyit\Users;
use Teyit\View;

$I = '(?<id>\d+)';

/** Ayarlar: anahtar → [etiket, en az, en çok]. */
const RULE_FIELDS = [
    'dormant_days'      => ['Kullanılmıyor sayılma süresi (gün)', 7, 730],
    'campaign_days'     => ['Kampanya varsayılan süresi (gün)', 3, 90],
    'stale_import_days' => ['Erişim listesi eski sayılma süresi (gün)', 7, 365],
];

/** "7,3,1" biçimindeki hatırlatma günlerini doğrular. */
function reminder_days_or_fail(string $v): string
{
    $parts = array_filter(array_map('trim', explode(',', $v)), static fn ($p) => $p !== '');
    foreach ($parts as $p) {
        if (!ctype_digit($p) || (int) $p > 60) {
            throw new \DomainException('Hatırlatma günleri 0–60 arası sayılar olmalı, virgülle ayrılmış (ör. 7,3,1).');
        }
    }
    $parts = array_unique(array_map('intval', $parts));
    rsort($parts);
    return implode(',', $parts);
}

return [
    // ---------------------------------------------------------------- Oturum
    ['GET', '/login', static function () {
        if (Auth::user()) {
            redirect('/');
        }
        return View::render('login', ['title' => 'Giriş', 'ldap' => Ldap::enabled()], 'layout_bare');
    }],

    ['POST', '/login', static function () {
        $r = Auth::attempt(post('email'), (string) ($_POST['password'] ?? ''));
        if ($r === 'ok') {
            redirect('/');
        }
        if ($r === 'totp') {
            redirect('/login/2fa');
        }
        flash('error', $r === 'ldap_down' ? 'Dizin sunucusuna ulaşılamadı. Bir süre sonra yeniden deneyin.' : 'Kullanıcı adı ya da parola hatalı.');
        redirect('/login');
    }],

    ['GET', '/login/2fa', static function () {
        if (!Auth::pendingTotp()) {
            redirect('/login');
        }
        return View::render('login_2fa', ['title' => 'İki aşamalı doğrulama'], 'layout_bare');
    }],

    ['POST', '/login/2fa', static function () {
        if (Auth::attemptTotp(post('code'))) {
            redirect('/');
        }
        flash('error', Auth::pendingTotp() ? 'Kod hatalı. Uygulamadaki güncel kodu girin.' : 'Süre doldu, yeniden giriş yapın.');
        redirect(Auth::pendingTotp() ? '/login/2fa' : '/login');
    }],

    ['POST', '/logout', static function () {
        Audit::log('logout', 'user', (string) Auth::id());
        Auth::logout();
        redirect('/login');
    }],

    // Parola belirleme bağlantısı (e-postayla gelir).
    ['GET', '/set-password/(?<token>[a-f0-9]{48})', static function (string $token) {
        return View::render('set_password', ['title' => 'Parola belirle', 'u' => Users::inviteUser($token), 'token' => $token], 'layout_bare');
    }],

    ['POST', '/set-password/(?<token>[a-f0-9]{48})', static function (string $token) {
        guard(static function () use ($token) {
            Users::acceptInvite($token, (string) ($_POST['password'] ?? ''), (string) ($_POST['confirm'] ?? ''));
            flash('ok', 'Parolanız belirlendi. E-posta adresiniz ve yeni parolanızla girin.');
            return '/login';
        }, "/set-password/$token");
    }],

    // ---------------------------------------------------------------- Panel
    ['GET', '/', static function () {
        $u = Auth::require('view');
        if (setting('setup_done', '0') !== '1' && $u['role'] === 'admin') {
            redirect('/setup');
        }
        return View::render('dashboard', [
            'title'     => 'Panel',
            's'         => Stats::summary(),
            'campaigns' => Stats::activeCampaigns(),
            'closed'    => Stats::lastClosed(),
            'leavers'   => Stats::leavers(),
            'apps'      => Stats::appFreshness(),
            'mine'      => (int) Db::value("SELECT COUNT(*) FROM review_items i JOIN campaigns c ON c.id = i.campaign_id
                                             WHERE c.status = 'active' AND i.reviewer_user_id = ? AND i.decision = 'pending'", [$u['id']]),
        ]);
    }],

    // ---------------------------------------------------------------- Yönetim
    ['GET', '/audit', static function () {
        Auth::require('view');
        $page = max(1, (int) query('page', '1'));
        $per = 100;
        $rows = Db::all(
            'SELECT a.*, u.name AS user_name FROM audit_log a LEFT JOIN users u ON u.id = a.user_id
           ORDER BY a.id DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per)
        );
        return View::render('audit', ['title' => 'Denetim izi', 'rows' => $rows, 'page' => $page, 'more' => count($rows) === $per]);
    }],

    ['GET', '/users', static function () {
        Auth::require('admin');
        return View::render('users', [
            'title' => 'Kullanıcılar',
            'users' => Db::all("SELECT id, email, name, role, is_active, last_login_at, totp_enabled, auth_source,
                                       (SELECT COUNT(*) FROM invites i WHERE i.user_id = users.id AND i.used_at IS NULL AND i.expires_at > NOW()) AS open_invite
                                  FROM users ORDER BY FIELD(role, 'admin', 'editor', 'viewer', 'reviewer'), name"),
        ]);
    }],

    ['POST', '/users', static function () {
        Auth::require('admin');
        guard(static function () {
            $email = mb_strtolower(post('email'));
            $name = post('name');
            $role = post('role');
            $pass = (string) ($_POST['password'] ?? '');
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $name === '' || !isset(ROLES[$role])) {
                throw new \DomainException('Geçerli e-posta, ad ve rol girin.');
            }
            if ($pass !== '' && mb_strlen($pass) < 12) {
                throw new \DomainException('Parola en az 12 karakter olmalı.');
            }
            if (Db::value('SELECT 1 FROM users WHERE email = ?', [$email])) {
                throw new \DomainException('Bu e-posta zaten kayıtlı.');
            }
            $id = Db::insert('INSERT INTO users (email, name, role, password_hash) VALUES (?, ?, ?, ?)',
                [$email, mb_substr($name, 0, 120), $role, password_hash($pass !== '' ? $pass : bin2hex(random_bytes(32)), PASSWORD_DEFAULT)]);
            Audit::log('user.create', 'user', (string) $id, ['email' => $email, 'role' => $role]);
            if ($pass === '') {
                // Parola verilmediyse e-postayla parola belirleme bağlantısı.
                $token = Users::invite($id);
                $st = Notify::invite(['id' => $id, 'name' => $name, 'email' => $email], $token);
                flash('ok', $st === 'sent' ? "$name eklendi; parola belirleme bağlantısı e-postayla gönderildi."
                    : "$name eklendi. E-posta gönderilmedi; bu bağlantıyı kendisine iletin (7 gün geçerli): " . Notify::url('/set-password/' . $token));
            } else {
                flash('ok', "$name eklendi.");
            }
        }, '/users');
    }],

    ['POST', "/users/$I", static function (string $id) {
        $me = Auth::require('admin');
        guard(static function () use ($id, $me) {
            $target = Db::one('SELECT * FROM users WHERE id = ?', [(int) $id]) ?? throw new HttpError(404);
            $role = post('role');
            $active = post('is_active') === '1' ? 1 : 0;
            if (!isset(ROLES[$role])) {
                throw new \DomainException('Geçersiz rol.');
            }
            if ((int) $target['id'] === (int) $me['id'] && ($role !== 'admin' || !$active)) {
                throw new \DomainException('Kendi yönetici yetkinizi kaldıramazsınız.');
            }
            $pass = (string) ($_POST['password'] ?? '');
            if ($pass !== '' && $target['auth_source'] !== 'local') {
                throw new \DomainException('Dizin hesabının parolası dizinde değişir.');
            }
            if ($pass !== '' && mb_strlen($pass) < 12) {
                throw new \DomainException('Parola en az 12 karakter olmalı.');
            }
            Db::exec('UPDATE users SET role = ?, is_active = ? WHERE id = ?', [$role, $active, $target['id']]);
            if ($pass !== '') {
                Db::exec('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($pass, PASSWORD_DEFAULT), $target['id']]);
            }
            Audit::log('user.update', 'user', (string) $target['id'], ['role' => $role, 'active' => $active, 'password_reset' => $pass !== '']);
            flash('ok', "{$target['name']} güncellendi.");
        }, '/users');
    }],

    ['POST', "/users/$I/2fa-reset", static function (string $id) {
        $me = Auth::require('admin');
        guard(static function () use ($id, $me) {
            $u = Db::one('SELECT * FROM users WHERE id = ? AND totp_enabled = 1', [(int) $id]) ?? throw new \DomainException('Bu kullanıcının iki aşamalı doğrulaması açık değil.');
            if ((int) $u['id'] === (int) $me['id']) {
                throw new \DomainException('Kendi doğrulamanızı Güvenlik sayfasından kapatın.');
            }
            Db::exec('UPDATE users SET totp_enabled = 0, totp_secret = NULL, totp_last_step = NULL WHERE id = ?', [$u['id']]);
            Audit::log('user.2fa_reset', 'user', (string) $u['id'], ['email' => $u['email']]);
            flash('ok', "{$u['name']} için iki aşamalı doğrulama sıfırlandı. Bir sonraki girişte yeniden kurması gerekir" . (setting('require_2fa', '0') === '1' && in_array($u['role'], ['admin', 'editor'], true) ? ' (kurum politikası gereği zorunlu).' : '.'));
        }, '/users');
    }],

    ['POST', "/users/$I/invite", static function (string $id) {
        Auth::require('admin');
        guard(static function () use ($id) {
            $u = Db::one("SELECT * FROM users WHERE id = ? AND is_active = 1 AND auth_source = 'local'", [(int) $id]) ?? throw new \DomainException('Yerel ve etkin bir kullanıcı seçin.');
            $token = Users::invite((int) $u['id']);
            $st = Notify::invite($u, $token);
            flash('ok', $st === 'sent' ? "{$u['name']} için yeni bağlantı e-postayla gönderildi."
                : "E-posta gönderilmedi; bu bağlantıyı {$u['name']} kişisine iletin (7 gün geçerli): " . Notify::url('/set-password/' . $token));
        }, '/users');
    }],

    ['GET', '/settings', static function () {
        Auth::require('admin');
        return View::render('settings', ['title' => 'Ayarlar', 'fields' => RULE_FIELDS]);
    }],

    ['POST', '/settings', static function () {
        Auth::require('admin');
        guard(static function () {
            $vals = ['org_name' => mb_substr(post('org_name'), 0, 200)];
            if ($vals['org_name'] === '') {
                throw new \DomainException('Kurum adı boş olamaz.');
            }
            foreach (RULE_FIELDS as $k => [$label, $min, $max]) {
                $v = post($k);
                if (!ctype_digit($v) || (int) $v < $min || (int) $v > $max) {
                    throw new \DomainException("$label $min–$max arasında olmalı.");
                }
                $vals[$k] = $v;
            }
            $vals['reminder_days'] = reminder_days_or_fail(post('reminder_days'));
            $vals['require_2fa'] = post('require_2fa') === '1' ? '1' : '0';
            Db::tx(static function () use ($vals) {
                foreach ($vals as $k => $v) {
                    Db::exec('REPLACE INTO settings (k, v) VALUES (?, ?)', [$k, $v]);
                }
                settings_reset();
            });
            Audit::log('settings.update', 'settings', null, $vals);
            flash('ok', 'Ayarlar kaydedildi.');
        }, '/settings');
    }],

    // ---------------------------------------------------------------- İlk kurulum sihirbazı
    ['GET', '/setup', static function () {
        Auth::require('admin');
        return View::render('setup', ['title' => 'İlk kurulum', 'fields' => RULE_FIELDS,
            'ldap' => Ldap::status(), 'glpi' => \Teyit\Glpi::enabled(), 'mail' => \Teyit\Mailer::transport()]);
    }],

    ['POST', '/setup', static function () {
        Auth::require('admin');
        guard(static function () {
            $org = trim(mb_substr(post('org_name'), 0, 200));
            if ($org === '') {
                throw new \DomainException('Kurum adını yazın.');
            }
            $vals = ['org_name' => $org, 'require_2fa' => post('require_2fa') === '1' ? '1' : '0', 'setup_done' => '1'];
            foreach (RULE_FIELDS as $k => [$label, $min, $max]) {
                $v = post($k, setting($k));
                if (!ctype_digit($v) || (int) $v < $min || (int) $v > $max) {
                    throw new \DomainException("$label $min–$max arasında olmalı.");
                }
                $vals[$k] = $v;
            }
            $vals['reminder_days'] = reminder_days_or_fail(post('reminder_days', setting('reminder_days', '7,3,1')));
            Db::tx(static function () use ($vals) {
                foreach ($vals as $k => $v) {
                    Db::exec('REPLACE INTO settings (k, v) VALUES (?, ?)', [$k, $v]);
                }
                settings_reset();
            });
            Audit::log('settings.setup', 'settings', null, $vals);
            flash('ok', 'Kurulum tamamlandı. Şimdi personel listesini alın.');
            return Ldap::syncEnabled() ? '/integrations' : '/people/import';
        }, '/setup');
    }],

    // ---------------------------------------------------------------- Hesap
    ['GET', '/me/security', static function () {
        $u = Auth::requireLogin();
        $row = Db::one('SELECT totp_enabled, auth_source FROM users WHERE id = ?', [$u['id']]);
        if (!(int) $row['totp_enabled'] && empty($_SESSION['totp_setup'])) {
            $_SESSION['totp_setup'] = Totp::newSecret();
        }
        return View::render('me_security', [
            'title'   => 'Güvenlik',
            'enabled' => (int) $row['totp_enabled'] === 1,
            'local'   => $row['auth_source'] === 'local',
            'secret'  => $_SESSION['totp_setup'] ?? null,
            'uri'     => isset($_SESSION['totp_setup']) ? Totp::uri($_SESSION['totp_setup'], $u['email']) : null,
        ]);
    }],

    ['POST', '/me/password', static function () {
        $u = Auth::requireLogin();
        guard(static function () use ($u) {
            $row = Db::one('SELECT password_hash, auth_source FROM users WHERE id = ?', [$u['id']]);
            if ($row['auth_source'] !== 'local') {
                throw new \DomainException('Dizin hesabınızın parolası kurum dizininde değişir.');
            }
            if (!password_verify((string) ($_POST['current'] ?? ''), $row['password_hash'])) {
                throw new \DomainException('Mevcut parola hatalı.');
            }
            $new = (string) ($_POST['new'] ?? '');
            if (mb_strlen($new) < 12) {
                throw new \DomainException('Yeni parola en az 12 karakter olmalı.');
            }
            if ($new !== (string) ($_POST['confirm'] ?? '')) {
                throw new \DomainException('Yeni parolalar eşleşmiyor.');
            }
            Db::exec('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $u['id']]);
            session_regenerate_id(true);
            Audit::log('user.password_change', 'user', (string) $u['id']);
            flash('ok', 'Parola değiştirildi.');
        }, '/me/security');
    }],

    ['POST', '/me/2fa/enable', static function () {
        $u = Auth::requireLogin();
        guard(static function () use ($u) {
            $secret = $_SESSION['totp_setup'] ?? throw new \DomainException('Kurulum süresi doldu, sayfayı yenileyin.');
            $step = Totp::verify($secret, post('code'));
            if ($step === null) {
                throw new \DomainException('Kod doğrulanamadı. Uygulamadaki güncel 6 haneli kodu girin.');
            }
            Db::exec('UPDATE users SET totp_secret = ?, totp_enabled = 1, totp_last_step = ? WHERE id = ?', [$secret, $step, $u['id']]);
            unset($_SESSION['totp_setup']);
            Audit::log('user.2fa_enable', 'user', (string) $u['id']);
            flash('ok', 'İki aşamalı doğrulama etkin.');
        }, '/me/security');
    }],

    ['POST', '/me/2fa/disable', static function () {
        $u = Auth::requireLogin();
        guard(static function () use ($u) {
            if (setting('require_2fa', '0') === '1' && in_array($u['role'], ['admin', 'editor'], true)) {
                throw new \DomainException('Kurum politikası gereği rolünüz için iki aşamalı doğrulama kapatılamaz.');
            }
            $row = Db::one('SELECT totp_secret, totp_last_step FROM users WHERE id = ?', [$u['id']]);
            if (Totp::verify((string) $row['totp_secret'], post('code'), $row['totp_last_step'] === null ? null : (int) $row['totp_last_step']) === null) {
                throw new \DomainException('Kod hatalı. Kapatmak için uygulamadaki güncel kodu girin.');
            }
            Db::exec('UPDATE users SET totp_secret = NULL, totp_enabled = 0, totp_last_step = NULL WHERE id = ?', [$u['id']]);
            Audit::log('user.2fa_disable', 'user', (string) $u['id']);
            flash('ok', 'İki aşamalı doğrulama kapatıldı.');
        }, '/me/security');
    }],
];
