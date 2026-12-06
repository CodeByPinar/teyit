<?php
declare(strict_types=1);

use Teyit\Access;
use Teyit\Auth;
use Teyit\Csv;
use Teyit\Db;
use Teyit\HttpError;
use Teyit\People;
use Teyit\Teyit;
use Teyit\View;

$I = '(?<id>\d+)';
$T = '(?<token>[a-f0-9]{32})';

/**
 * İki adımlı CSV yükleme: dosya kontrol edilir, deneme amaçlı içe aktarılıp geri
 * alınır, özet gösterilir; kullanıcı onaylarsa gerçekten kaydedilir.
 */
function pending_upload(string $token): ?array
{
    $p = $_SESSION['upload_pending'][$token] ?? null;
    return $p !== null && is_file($p['path']) && (int) $p['user'] === Auth::id() ? $p : null;
}

function stash_upload(string $tmp, array $meta): string
{
    $token = bin2hex(random_bytes(16));
    $dest = data_dir('pending') . "/$token.csv";
    if (!(PHP_SAPI === 'cli' ? copy($tmp, $dest) : move_uploaded_file($tmp, $dest))) {
        throw new \DomainException('Dosya geçici olarak saklanamadı.');
    }
    $_SESSION['upload_pending'] = array_slice($_SESSION['upload_pending'] ?? [], -4, null, true);
    $_SESSION['upload_pending'][$token] = $meta + ['path' => $dest, 'user' => Auth::id()];
    return $token;
}

function drop_upload(string $token): void
{
    $p = $_SESSION['upload_pending'][$token] ?? null;
    if ($p) {
        @unlink($p['path']);
    }
    unset($_SESSION['upload_pending'][$token]);
}

return [
    ['GET', '/people', static function () {
        Auth::require('view');
        $f = ['q' => query('q'), 'status' => query('status'), 'department' => query('department'), 'flag' => query('flag')];
        return View::render('people', ['title' => 'Kişiler', 'rows' => People::list($f), 'f' => $f, 'departments' => People::departments(),
            'last' => Db::one("SELECT * FROM imports WHERE kind = 'people' ORDER BY id DESC LIMIT 1")]);
    }],

    ['GET', '/people.csv', static function () {
        Auth::require('view');
        Csv::send('kisiler-' . date('Ymd') . '.csv', ['Ad soyad', 'Kullanıcı adı', 'E-posta', 'Sicil', 'Birim', 'Unvan', 'Yönetici', 'Durum', 'Ayrılış', 'Erişim sayısı'],
            array_map(static fn ($r) => [$r['name'], $r['username'], $r['email'], $r['employee_no'], $r['department'], $r['title'], $r['manager_name'],
                Teyit::PERSON_STATUSES[$r['status']], $r['left_on'], $r['access_n']], People::list()));
    }],

    ['GET', "/people/$I", static function (string $id) {
        Auth::require('view');
        $p = People::get((int) $id) ?? throw new HttpError(404, 'Kişi bulunamadı.');
        return View::render('person', [
            'title' => $p['name'], 'p' => $p,
            'access' => Access::current(['person_id' => (int) $id]),
            'reports' => Db::all('SELECT id, name, title, status FROM people WHERE manager_id = ? ORDER BY status = \'active\' DESC, name', [(int) $id]),
            'reviews' => Db::all('SELECT i.*, c.code, c.name AS campaign_name, u.name AS reviewer_name FROM review_items i JOIN campaigns c ON c.id = i.campaign_id
                                   LEFT JOIN users u ON u.id = i.reviewer_user_id WHERE i.person_id = ? ORDER BY i.id DESC LIMIT 100', [(int) $id]),
            'sod' => array_values(array_filter(\Teyit\Sod::conflicts(), static fn ($c) => (int) $c['person_id'] === (int) $id)),
        ]);
    }],

    ['GET', '/people/import', static function () {
        Auth::require('edit');
        return View::render('people_import', ['title' => 'Personel listesi yükle', 'imports' => Db::all(
            "SELECT i.*, u.name AS user_name FROM imports i LEFT JOIN users u ON u.id = i.created_by WHERE i.kind = 'people' ORDER BY i.id DESC LIMIT 10"),
            'count' => (int) Db::value('SELECT COUNT(*) FROM people')]);
    }],

    ['POST', '/people/import', static function () {
        Auth::require('edit');
        guard(static function () {
            [$tmp, $name, $sha] = upload_csv('file');
            $rows = People::fromCsv(Csv::parse($tmp));
            $full = post('full') === '1';
            People::sync($rows, 'csv', $full, $name, $sha, true); // dosya ve tekrar kontrolü
            return '/people/import/' . stash_upload($tmp, ['kind' => 'people', 'name' => $name, 'sha' => $sha, 'full' => $full]);
        }, '/people/import');
    }],

    ['GET', "/people/import/$T", static function (string $token) {
        Auth::require('edit');
        $p = pending_upload($token);
        if ($p === null || $p['kind'] !== 'people') {
            flash('error', 'Bu yükleme artık yok. Dosyayı yeniden seçin.');
            redirect('/people/import');
        }
        $rows = People::fromCsv(Csv::parse($p['path']));
        $r = People::sync($rows, 'csv', $p['full'], $p['name'], $p['sha'], true);
        return View::render('people_confirm', ['title' => 'Personel listesini kontrol et', 'r' => $r, 'p' => $p, 'token' => $token,
            'sample' => array_slice($rows, 0, 8)]);
    }],

    ['POST', "/people/import/$T", static function (string $token) {
        Auth::require('edit');
        $p = pending_upload($token);
        if (post('action') === 'cancel' || $p === null) {
            drop_upload($token);
            flash($p ? 'ok' : 'error', $p ? 'Yükleme iptal edildi; hiçbir şey kaydedilmedi.' : 'Bu yükleme artık yok.');
            redirect('/people/import');
        }
        guard(static function () use ($p, $token) {
            $r = People::sync(People::fromCsv(Csv::parse($p['path'])), 'csv', $p['full'], $p['name'], $p['sha']);
            keep_import_file($r['code'], $p['path']);
            drop_upload($token);
            flash('ok', "{$r['code']} kaydedildi: {$r['added']} yeni kişi, {$r['changed']} güncellenen" . ($r['gone'] ? ", {$r['gone']} ayrıldı olarak işaretlenen" : '') . '.'
                . ($r['leavers_with_access'] ? " Ayrılmış {$r['leavers_with_access']} kişinin hâlâ erişimi var." : ''));
            return '/people';
        }, "/people/import/$token");
    }],
];
