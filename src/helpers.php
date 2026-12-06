<?php
declare(strict_types=1);

use \Teyit\Csrf;
use \Teyit\Teyit;

function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $path): never
{
    if (PHP_SAPI === 'cli') {
        throw new \RuntimeException("Yönlendirme: $path"); // testlerde süreç bitmesin
    }
    header('Location: ' . $path, true, 303);
    exit;
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(Csrf::token()) . '">';
}

function abort(int $code, string $message = ''): never
{
    throw new \Teyit\HttpError($code, $message);
}

function post(string $key, string $default = ''): string
{
    $v = $_POST[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

function query(string $key, string $default = ''): string
{
    $v = $_GET[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

function client_ip(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? 'cli';
}

const ROLES = [
    'admin'    => 'Yönetici',
    'editor'   => 'Erişim sorumlusu',
    'viewer'   => 'Denetçi',
    'reviewer' => 'Gözden geçiren',
];

function fmt_date(?string $d, bool $withTime = false): string
{
    if (!$d) {
        return '—';
    }
    $ts = strtotime($d);
    return $ts ? date($withTime ? 'd.m.Y H:i' : 'd.m.Y', $ts) : '—';
}

/** Ay sayısını okunur süreye çevirir: 18 → "1 yıl 6 ay", 120 → "10 yıl". */
function fmt_months(?int $m): string
{
    if ($m === null) {
        return '—';
    }
    $y = intdiv($m, 12);
    $r = $m % 12;
    return trim(($y ? "$y yıl " : '') . ($r ? "$r ay" : ''));
}

function setting(string $key, string $default = ''): string
{
    $cache = &settings_cache();
    if ($cache === null) {
        $cache = [];
        foreach (\Teyit\Db::all('SELECT k, v FROM settings') as $row) {
            $cache[$row['k']] = $row['v'];
        }
    }
    return $cache[$key] ?? $default;
}

/** Ayar önbelleği; ayarlar kaydedilince (ve testlerde) sıfırlanır. */
function &settings_cache(): ?array
{
    static $cache = null;
    return $cache;
}

function settings_reset(): void
{
    $c = &settings_cache();
    $c = null;
}

/**
 * Bir POST işlemini çalıştırır; iş kuralı ihlallerini (DomainException ya da
 * tetikleyicilerin SIGNAL'i) kullanıcıya flash mesajı olarak gösterip geri döner.
 * İşlev "/" ile başlayan bir yol döndürürse oraya gidilir.
 */
function guard(callable $fn, string $back): never
{
    try {
        $result = $fn();
        if (is_string($result) && str_starts_with($result, '/')) {
            $back = $result;
        }
    } catch (\DomainException $e) {
        flash('error', $e->getMessage());
    } catch (\PDOException $e) {
        $msg = \Teyit\Db::ruleViolation($e);
        if ($msg === null) {
            throw $e;
        }
        flash('error', $msg);
    }
    redirect($back);
}

function id_or_null(mixed $v): ?int
{
    return ctype_digit((string) ($v ?? '')) && (int) $v > 0 ? (int) $v : null;
}

function active_users(): array
{
    static $u = null;
    return $u ??= \Teyit\Db::all('SELECT id, name, email, role FROM users WHERE is_active = 1 ORDER BY name');
}

function user_options(?int $selected, bool $blank = true, string $blankLabel = '—'): string
{
    $html = $blank ? '<option value="">' . e($blankLabel) . '</option>' : '';
    foreach (active_users() as $u) {
        $html .= '<option value="' . (int) $u['id'] . '"' . ((int) $u['id'] === $selected ? ' selected' : '') . '>' . e($u['name']) . '</option>';
    }
    return $html;
}

function options(array $map, ?string $selected, string $blank = ''): string
{
    $html = $blank !== '' ? '<option value="">' . e($blank) . '</option>' : '';
    foreach ($map as $k => $label) {
        $html .= '<option value="' . e((string) $k) . '"' . ((string) $k === (string) $selected ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    return $html;
}

/** Satırlardan [id => ad] haritası. */
function id_map(array $rows, string $label = 'name'): array
{
    $out = [];
    foreach ($rows as $r) {
        $out[(int) $r['id']] = $r[$label];
    }
    return $out;
}

function is_overdue(?string $date): bool
{
    return $date !== null && $date !== '' && $date < date('Y-m-d');
}

/** Durum rozeti. Ton: ok | part | crit | low | muted. */
function status_badge(string $kind, ?string $status): string
{
    static $tones = [
        'campaign'    => ['draft' => 'muted', 'active' => 'part', 'closed' => 'ok'],
        'decision'    => ['pending' => 'part', 'keep' => 'ok', 'revoke' => 'crit'],
        'remediation' => ['none' => 'muted', 'open' => 'crit', 'done_manual' => 'part', 'verified' => 'ok'],
        'person'      => ['active' => 'ok', 'leaver' => 'crit', 'disabled' => 'muted'],
    ];
    $labels = match ($kind) {
        'campaign'    => Teyit::CAMPAIGN_STATUSES,
        'decision'    => Teyit::DECISIONS,
        'remediation' => Teyit::REMEDIATION,
        'person'      => Teyit::PERSON_STATUSES,
        default       => [],
    };
    if ($status === null || $status === '') {
        return '<span class="badge t-muted">—</span>';
    }
    $tone = $tones[$kind][$status] ?? 'muted';
    return '<span class="badge t-' . $tone . '">' . e($labels[$status] ?? $status) . '</span>';
}

/** Risk işaretleri: küçük rozetler. $note: görev ayrılığı açıklaması gibi ek bilgi. */
function flag_badges(string|array|null $flags, ?string $note = null): string
{
    $list = is_array($flags) ? $flags : set_list($flags);
    $html = '';
    foreach (array_keys(Teyit::FLAGS) as $f) {
        if (in_array($f, $list, true)) {
            [$label, $hint] = Teyit::FLAGS[$f];
            $html .= '<span class="flag flag-' . e($f) . '" title="' . e($hint . ($f === 'sod' && $note ? ' ' . $note : '')) . '">' . e($label) . '</span>';
        }
    }
    return $html;
}

/** Son giriş hücresi: tarih ve "kullanılmıyor" uyarısı. */
function last_login_cell(?string $d, ?int $appDormant = null): string
{
    if (!$d) {
        return '<span class="muted">bilinmiyor</span>';
    }
    $days = -(int) days_until($d);
    $cls = \Teyit\Access::isDormant($d, $appDormant) ? 'warn-text' : 'muted';
    return e(fmt_date($d)) . '<div class="' . $cls . '">' . ($days <= 0 ? 'bugün' : "$days gün önce") . '</div>';
}

/** Uyum skoru göstergesi (SVG halka; CSP satır içi stile izin vermediği için öznitelikler). */
function gauge_svg(int $score, string $label = '/ 100'): string
{
    $r = 50;
    $c = 2 * M_PI * $r;
    $dash = round($c * max(0, min(100, $score)) / 100, 2);
    $tone = $score >= 85 ? 'g-ok' : ($score >= 50 ? 'g-part' : 'g-crit');
    return '<svg class="gauge" viewBox="0 0 120 120" role="img" aria-label="Uyum skoru ' . $score . '/100">'
        . '<circle class="track" cx="60" cy="60" r="' . $r . '"/>'
        . '<circle class="val ' . $tone . '" cx="60" cy="60" r="' . $r . '" stroke-dasharray="' . $dash . ' ' . round($c, 2) . '" transform="rotate(-90 60 60)"/>'
        . '<text x="60" y="64" text-anchor="middle">' . $score . '</text>'
        . '<text class="sub" x="60" y="80" text-anchor="middle">' . e($label) . '</text></svg>';
}

/** Yatay yüzde çubuğu (SVG). */
function pct_bar(int $pct): string
{
    $w = max(0, min(100, $pct));
    $cls = $w >= 85 ? 'seg-ok' : 'seg-part';
    return '<svg class="bar" viewBox="0 0 100 10" preserveAspectRatio="none" aria-hidden="true">'
        . '<rect class="seg-none" x="0" y="0" width="100" height="10"/>'
        . ($w > 0 ? '<rect class="' . $cls . '" x="0" y="0" width="' . $w . '" height="10"/>' : '')
        . '</svg>';
}

/**
 * Satır içi SVG ikon (CSP'ye takılmaz, ek istek yok). Çizgiler currentColor ile boyanır.
 */
function icon(string $name, string $cls = ''): string
{
    static $p = [
        'home'     => '<path d="M3 11l9-7 9 7v9a1 1 0 0 1-1 1h-5v-6h-6v6H4a1 1 0 0 1-1-1z"/>',
        'search'   => '<circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/>',
        'shield'   => '<path d="M12 3l8 3v6c0 4.5-3.4 8.3-8 9-4.6-.7-8-4.5-8-9V6z"/><path d="M9 12l2 2 4-4"/>',
        'list'     => '<path d="M9 6h11M9 12h11M9 18h11M4 6h.01M4 12h.01M4 18h.01"/>',
        'file'     => '<path d="M14 3H6a1 1 0 0 0-1 1v16a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V8z"/><path d="M14 3v5h5M9 13h6M9 17h6"/>',
        'folder'   => '<path d="M3 7a1 1 0 0 1 1-1h5l2 2h9a1 1 0 0 1 1 1v9a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1z"/>',
        'chart'    => '<path d="M4 20h16M7 16v-5M12 16V6M17 16v-8"/>',
        'users'    => '<circle cx="9" cy="8" r="3.5"/><path d="M3 20c0-3.3 2.7-6 6-6s6 2.7 6 6M16 4.5a3.5 3.5 0 0 1 0 7M18 14c2 .6 3.5 2.9 3.5 6"/>',
        'sliders'  => '<path d="M4 6h9M17 6h3M4 12h3M11 12h9M4 18h11M19 18h1"/><circle cx="15" cy="6" r="2"/><circle cx="9" cy="12" r="2"/><circle cx="17" cy="18" r="2"/>',
        'history'  => '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5M12 7v5l3 2"/>',
        'sun'      => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
        'moon'     => '<path d="M20 14.5A8 8 0 0 1 9.5 4a8 8 0 1 0 10.5 10.5z"/>',
        'logout'   => '<path d="M15 4h4a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1h-4M10 16l-4-4 4-4M6 12h10"/>',
        'menu'     => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'check'    => '<circle cx="12" cy="12" r="9"/><path d="M8 12l3 3 5-6"/>',
        'alert'    => '<path d="M12 3l10 18H2z"/><path d="M12 10v4M12 17.5v.01"/>',
        'clock'    => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'lock'     => '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
        'truck'    => '<path d="M2 6h12v10H2zM14 10h4l3 3v3h-7z"/><circle cx="6" cy="18" r="2"/><circle cx="17" cy="18" r="2"/>',
        'scale'    => '<path d="M12 3v18M5 21h14M5 7h14M5 7l-3 7a3 3 0 0 0 6 0zM19 7l-3 7a3 3 0 0 0 6 0z"/>',
        'database' => '<ellipse cx="12" cy="5" rx="8" ry="3"/><path d="M4 5v14c0 1.7 3.6 3 8 3s8-1.3 8-3V5M4 12c0 1.7 3.6 3 8 3s8-1.3 8-3"/>',
        'inbox'    => '<path d="M3 13l3-8h12l3 8v6a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1z"/><path d="M3 13h5l1 3h6l1-3h5"/>',
        'trash'    => '<path d="M4 7h16M10 11v6M14 11v6M6 7l1 13a1 1 0 0 0 1 1h8a1 1 0 0 0 1-1l1-13M9 7V4h6v3"/>',
        'doc'      => '<path d="M14 3H6a1 1 0 0 0-1 1v16a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V8z"/><path d="M14 3v5h5M8 12h8M8 16h5"/>',
        'pen'      => '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="M13.5 6.5l4 4"/>',
        'globe'    => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c2.5 2.7 3.8 5.7 3.8 9s-1.3 6.3-3.8 9c-2.5-2.7-3.8-5.7-3.8-9S9.5 5.7 12 3z"/>',
        'tags'     => '<path d="M3 12V4a1 1 0 0 1 1-1h8l9 9-9 9z"/><circle cx="8" cy="8" r="1.5"/>',
        'server'   => '<rect x="3" y="4" width="18" height="7" rx="1"/><rect x="3" y="13" width="18" height="7" rx="1"/><path d="M7 7.5h.01M7 16.5h.01"/>',
        'bug'      => '<path d="M8 8a4 4 0 0 1 8 0v1H8z"/><rect x="7" y="9" width="10" height="11" rx="5"/><path d="M12 13v7M3 13h4M17 13h4M4 7l3 2M20 7l-3 2M4 20l3-2M20 20l-3-2"/>',
        'radar'    => '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><path d="M12 12l6-6"/><circle cx="12" cy="12" r="1"/>',
        'upload'   => '<path d="M12 16V4M7 9l5-5 5 5M4 16v3a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-3"/>',
        'flag'     => '<path d="M5 21V4M5 4h11l-2 4 2 4H5"/>',
        'feed'     => '<path d="M5 5a14 14 0 0 1 14 14M5 11a8 8 0 0 1 8 8"/><circle cx="6" cy="18" r="1.5"/>',
        'grid'     => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
        'key'      => '<circle cx="8" cy="15" r="4"/><path d="M11 12l9-9M16 7l3 3M14 9l2 2"/>',
        'userx'    => '<circle cx="9" cy="8" r="3.5"/><path d="M3 20c0-3.3 2.7-6 6-6s6 2.7 6 6M17 8l4 4M21 8l-4 4"/>',
        'split'    => '<path d="M6 3v6a6 6 0 0 0 6 6 6 6 0 0 1 6 6M18 3v6a6 6 0 0 1-3 5.2M6 21v-2"/><circle cx="6" cy="3" r="1"/><circle cx="18" cy="3" r="1"/>',
        'mail'     => '<rect x="3" y="5" width="18" height="14" rx="1"/><path d="M3 7l9 6 9-6"/>',
        'link'     => '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>',
        'print'    => '<path d="M6 9V3h12v6M6 18H4a1 1 0 0 1-1-1v-6a1 1 0 0 1 1-1h16a1 1 0 0 1 1 1v6a1 1 0 0 1-1 1h-2"/><rect x="6" y="14" width="12" height="7"/>',
    ];
    return '<svg class="i' . ($cls !== '' ? ' ' . e($cls) : '') . '" viewBox="0 0 24 24" aria-hidden="true" focusable="false">'
        . ($p[$name] ?? $p['file']) . '</svg>';
}

/** Ad soyaddan iki harflik avatar metni. */
function initials(string $name): string
{
    $parts = preg_split('/\s+/u', trim($name)) ?: [];
    $first = $parts[0] ?? '';
    $last = count($parts) > 1 ? $parts[count($parts) - 1] : '';
    return mb_strtoupper(mb_substr($first, 0, 1) . mb_substr($last, 0, 1));
}

/** Boş ya da yalnız boşluksa null, değilse kırpılmış metin. */
function str_or_null(mixed $v, int $max = 0): ?string
{
    $v = trim((string) ($v ?? ''));
    if ($v === '') {
        return null;
    }
    return $max > 0 ? mb_substr($v, 0, $max) : $v;
}

/** YYYY-AA-GG biçiminde geçerli tarih mi? */
function is_date(?string $d): bool
{
    if ($d === null || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m)) {
        return false;
    }
    return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
}

/** Formdan gelen tarih (boş olabilir) → YYYY-AA-GG ya da null; geçersizse hata. */
function date_or_null(?string $v, string $label = 'Tarih'): ?string
{
    $v = trim((string) $v);
    if ($v === '') {
        return null;
    }
    if (!is_date($v)) {
        throw new \DomainException("$label geçersiz: $v");
    }
    return $v;
}

/** Formdan gelen tarih/saat (YYYY-AA-GGTSS:DD) → MariaDB DATETIME ya da null. */
function datetime_or_null(?string $v): ?string
{
    $v = trim((string) $v);
    if ($v === '') {
        return null;
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2})?$/', $v) || strtotime($v) === false) {
        throw new \DomainException("Geçersiz tarih/saat: $v");
    }
    return date('Y-m-d H:i:s', strtotime(str_replace('T', ' ', $v)));
}

/** Form tarih-saat alanı için değer. */
function dt_input(?string $v): string
{
    return $v ? date('Y-m-d\TH:i', strtotime($v)) : '';
}

/** Seçili kimlikleri (checkbox dizisi) tam sayı listesine çevirir. */
function id_list(mixed $v): array
{
    return array_values(array_unique(array_filter(array_map('intval', is_array($v) ? $v : []), static fn ($i) => $i > 0)));
}

/** SET kolonundan gelen virgüllü değeri diziye çevirir. */
function set_list(?string $v): array
{
    return $v === null || $v === '' ? [] : explode(',', $v);
}

/** Bugünden bir tarihe kalan gün (geçmişse negatif). */
function days_until(?string $date): ?int
{
    if (!$date) {
        return null;
    }
    $a = new DateTimeImmutable(date('Y-m-d'));
    $b = new DateTimeImmutable(substr($date, 0, 10));
    return (int) $a->diff($b)->format('%r%a');
}

/** Sunucu tarafında çizilen adım çubuğu (adımlar ayrı sayfalardaysa). $current 0'dan başlar. */
function stepper_nav(array $titles, int $current): string
{
    $html = '<ol class="stepper-nav" aria-label="Adımlar">';
    foreach (array_values($titles) as $i => $t) {
        $cls = $i < $current ? 'done' : ($i === $current ? 'current' : 'later');
        $html .= '<li class="' . $cls . '"><span class="s"' . ($i === $current ? ' aria-current="step"' : '') . '><span class="num">' . ($i + 1) . '</span><span class="lbl">' . e($t) . '</span></span></li>';
    }
    return $html . '</ol>';
}

/**
 * Yüklenen dosyayı doğrular. Dönüş: [geçici yol, özgün ad, SHA-256].
 * Yalnızca .csv / .txt kabul edilir (Excel'den "CSV UTF-8" olarak kaydedilir).
 */
function upload_csv(string $field, int $maxMb = 20): array
{
    $f = $_FILES[$field] ?? null;
    if (!is_array($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        throw new \DomainException('Dosya seçin.');
    }
    if ($f['error'] !== UPLOAD_ERR_OK) {
        throw new \DomainException($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE
            ? "Dosya çok büyük (en fazla $maxMb MB)." : 'Dosya yüklenemedi (hata ' . (int) $f['error'] . ').');
    }
    if ($f['size'] > $maxMb * 1024 * 1024) {
        throw new \DomainException("Dosya çok büyük (en fazla $maxMb MB).");
    }
    $name = mb_substr(basename((string) $f['name']), 0, 200);
    if (!preg_match('/\.(csv|txt)$/i', $name)) {
        throw new \DomainException('CSV dosyası seçin. Excel\'de "Farklı kaydet → CSV UTF-8 (virgülle ayrılmış)" kullanın.');
    }
    if (!is_uploaded_file($f['tmp_name']) && PHP_SAPI !== 'cli') {
        throw new \DomainException('Geçersiz yükleme.');
    }
    return [$f['tmp_name'], $name, hash_file('sha256', $f['tmp_name'])];
}

/** Uygulamanın yazabildiği veri dizini (bekleyen yüklemeler ve içe aktarılan dosyaların kopyası). */
function data_dir(string $sub = ''): string
{
    $base = rtrim((string) \Teyit\Config::get('data_dir', sys_get_temp_dir() . '/teyit'), '/');
    $dir = $sub === '' ? $base : "$base/$sub";
    if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
        throw new \RuntimeException("Veri dizini oluşturulamadı: $dir");
    }
    return $dir;
}

/** İçe aktarılan dosyanın sıkıştırılmış kopyası: kanıt olarak saklanır. */
function keep_import_file(string $code, string $path): void
{
    $data = @file_get_contents($path);
    if ($data !== false) {
        @file_put_contents(data_dir('imports') . "/$code.csv.gz", gzencode($data, 9));
    }
}
