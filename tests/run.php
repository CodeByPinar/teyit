<?php
declare(strict_types=1);

// Entegrasyon testleri — GERÇEK bir MariaDB'ye karşı çalışır ve test
// veritabanını SIFIRLAR. Asla üretim veritabanına yöneltmeyin.
//
//   TEYIT_CONFIG=tests/config.test.php php tests/run.php
//
// Testler uygulama hesabıyla (teyit_app) çalışır; böylece kuralların
// yalnızca uygulama kodunda değil, veritabanında da geçerli olduğu
// doğrulanır.

require __DIR__ . '/../src/bootstrap.php';

use Teyit\Access;
use Teyit\Auth;
use Teyit\Campaigns;
use Teyit\Config;
use Teyit\Csv;
use Teyit\Db;
use Teyit\Demo;
use Teyit\FakeDirectory;
use Teyit\FakeGlpi;
use Teyit\Glpi;
use Teyit\Ldap;
use Teyit\Notify;
use Teyit\People;
use Teyit\Seq;
use Teyit\Sod;
use Teyit\Stats;
use Teyit\Sync;
use Teyit\Teyit;
use Teyit\Users;

if (!str_contains((string) Config::get('db.dsn'), 'test')) {
    fwrite(STDERR, "Güvenlik: test veritabanı adında 'test' geçmeli.\n");
    exit(2);
}

$passed = 0;
$failed = 0;
function test(string $name, callable $fn): void
{
    global $passed, $failed;
    try {
        $fn();
        $passed++;
        echo "  \033[32m✓\033[0m $name\n";
    } catch (\Throwable $e) {
        $failed++;
        echo "  \033[31m✗\033[0m $name\n      " . get_class($e) . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ")\n";
    }
}
function ok(bool $cond, string $msg = 'beklenen koşul sağlanmadı'): void
{
    if (!$cond) {
        throw new \RuntimeException($msg);
    }
}
function throws(callable $fn, string $contains = ''): void
{
    try {
        $fn();
    } catch (\Throwable $e) {
        if ($contains !== '' && !str_contains($e->getMessage(), $contains)) {
            throw new \RuntimeException("Hata bekleniyordu ama mesaj farklı: {$e->getMessage()}");
        }
        return;
    }
    throw new \RuntimeException('Hata bekleniyordu, oluşmadı.' . ($contains ? " ($contains)" : ''));
}
function run_migrate(): int
{
    passthru(PHP_BINARY . ' ' . escapeshellarg(__DIR__ . '/../bin/migrate.php') . ' > ' . (PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null'), $code);
    return $code;
}
function reset_db(): void
{
    $mig = Db::connect('db_migrate');
    $mig->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach ($mig->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) {
        $mig->exec("DROP TABLE `$t`");
    }
    $mig->exec('SET FOREIGN_KEY_CHECKS = 1');
    ok(run_migrate() === 0, 'migration başarısız');
    settings_reset();
}

// ------------------------------------------------------------------ Sıfırla ve kur
echo "Test veritabanı sıfırlanıyor…\n";
reset_db();
$dataDir = (string) Config::get('data_dir');
foreach (['', '/pending', '/imports'] as $sub) {
    if (!is_dir($dataDir . $sub)) {
        mkdir($dataDir . $sub, 0700, true);
    }
}
array_map('unlink', array_merge(glob("$dataDir/pending/*") ?: [], glob("$dataDir/imports/*") ?: []));

$_SESSION = [];
// Şablonlardaki tanımsız dizin gibi uyarılar da test hatası sayılsın.
set_error_handler(static function (int $no, string $msg, string $file, int $line): bool {
    throw new \ErrorException($msg, 0, $no, $file, $line);
});
$mk = static function (string $email, string $role, string $name = ''): array {
    $name = $name ?: ucfirst((string) strtok($email, '@'));
    return ['id' => Db::insert('INSERT INTO users (email, name, role, password_hash) VALUES (?, ?, ?, ?)', [$email, $name, $role, password_hash('x', PASSWORD_DEFAULT)]),
        'email' => $email, 'name' => $name, 'role' => $role, 'totp_enabled' => 0];
};
$admin = $mk('admin@test.local', 'admin');
$editor = $mk('editor@test.local', 'editor');
Auth::actAs($editor);
$tmp = sys_get_temp_dir() . '/teyit-test-' . getmypid();
@mkdir($tmp, 0700);
$csv = static function (string $content) use ($tmp): array {
    $p = $tmp . '/' . bin2hex(random_bytes(4)) . '.csv';
    file_put_contents($p, $content);
    return Csv::parse($p);
};
$P = static fn (string $username): array => Db::one('SELECT * FROM people WHERE username = ?', [$username]);

// ------------------------------------------------------------------ Testler
echo "\nŞema\n";
test('migration tekrar çalıştırılabilir', fn () => ok(run_migrate() === 0));
test('kod üreteci PREFIX-YIL-NNNN', fn () => ok((bool) preg_match('/^TST-\d{4}-0001$/', Seq::next('TST'))));
test('uygulama hesabı tetikleyici silemez', fn () => throws(fn () => Db::exec('DROP TRIGGER trg_item_bu')));
test('varsayılan ayarlar yüklü', fn () => ok(setting('dormant_days') === '90' && setting('reminder_days') === '7,3,1' && setting('campaign_days') === '14'));
test('denetim izi değiştirilemez ve silinemez', function () {
    \Teyit\Audit::log('test', 'test', '1');
    throws(fn () => Db::exec('UPDATE audit_log SET action = ?', ['x']));
    throws(fn () => Db::exec('DELETE FROM audit_log'));
});

echo "\nYardımcılar\n";
test('durum metni kişi durumuna çevrilir', fn () => ok(Teyit::personStatus('') === 'active' && Teyit::personStatus('Aktif') === 'active'
    && Teyit::personStatus('Ayrıldı') === 'leaver' && Teyit::personStatus('Pasif') === 'disabled' && Teyit::personStatus('0') === 'leaver'));
test('tarih biçimleri ve AD zaman damgası okunur', fn () => ok(Teyit::parseDate('02.12.2026') === '2026-12-02 00:00:00'
    && Teyit::parseDate('2026-12-02 10:30') === '2026-12-02 10:30:00' && Teyit::parseDate('133800000000000000') !== null
    && Teyit::parseDate('31.02.2026') === null && Teyit::parseDate('0') === null));
test('CSV dışa aktarımında formül kaçışlanır', fn () => ok(Csv::cell('=HYPERLINK("x")') === "'=HYPERLINK(\"x\")" && Csv::cell('Ali') === 'Ali'));

echo "\nPersonel listesi\n";
$peopleCsv = "ad_soyad;kullanici_adi;eposta;birim;unvan;yonetici;durum;sicil\n"
    . "Ayşe Demir;ademir;ayse@test.local;Muhasebe;Müdür;;Çalışıyor;1\n"
    . "Mehmet Kaya;mkaya;mehmet@test.local;Muhasebe;Uzman;ademir;Çalışıyor;2\n"
    . "Fatma Şahin;fsahin;fatma@test.local;Muhasebe;Uzman;ayse@test.local;Çalışıyor;3\n"
    . "Kerem Taş;ktas;kerem@test.local;Satın Alma;Müdür;;Çalışıyor;4\n"
    . "Oğuz Kurt;okurt;oguz@test.local;Muhasebe;Uzman;yok.boyle;Çalışıyor;5\n";
test('Türkçe başlıklar ve noktalı virgül okunur', function () use ($csv, $peopleCsv) {
    $rows = People::fromCsv($csv($peopleCsv));
    ok(count($rows) === 5 && $rows[1]['manager'] === 'ademir' && $rows[0]['department'] === 'Muhasebe');
});
test('gerekli sütun yoksa açıklayıcı hata', fn () => throws(fn () => People::fromCsv($csv("birim;unvan\nA;B\n")), 'ad_soyad'));
test('geçersiz e-posta satır numarasıyla bildirilir', fn () => throws(fn () => People::fromCsv($csv("ad_soyad;eposta\nAli;ali@\n")), 'Satır 2'));
test('önizleme sonucu söyler ama hiçbir şey kaydetmez', function () use ($csv, $peopleCsv) {
    $r = People::sync(People::fromCsv($csv($peopleCsv)), 'csv', true, 'p.csv', str_repeat('a', 64), true);
    ok($r['added'] === 5 && (int) Db::value('SELECT COUNT(*) FROM people') === 0 && (int) Db::value('SELECT COUNT(*) FROM imports') === 0);
});
test('içe aktarma: kişiler, yöneticiler (kullanıcı adı ya da e-postayla), bulunamayan yönetici', function () use ($csv, $peopleCsv, $P) {
    $r = People::sync(People::fromCsv($csv($peopleCsv)), 'csv', true, 'p.csv', str_repeat('a', 64));
    ok($r['added'] === 5 && $r['manager_missing'] === 1, json_encode($r));
    ok((int) $P('mkaya')['manager_id'] === (int) $P('ademir')['id'] && (int) $P('fsahin')['manager_id'] === (int) $P('ademir')['id']);
    ok(str_starts_with($r['code'], 'KSL-'));
});
test('aynı dosya ikinci kez yüklenemez', fn () => throws(fn () => People::sync([['name' => 'X', 'username' => 'x']], 'csv', false, 'p.csv', str_repeat('a', 64)), 'daha önce'));
test('kısmi liste: olmayanlara dokunulmaz', function () use ($P) {
    $r = People::sync([['name' => 'Selin Çelik', 'username' => 'scelik', 'email' => 'selin@test.local', 'manager' => '']], 'csv', false);
    ok($r['added'] === 1 && $r['gone'] === 0 && $P('ademir')['status'] === 'active');
});

echo "\nErişim listeleri\n";
$logo = Access::saveApp(null, ['name' => 'Logo', 'owner_user_id' => $editor['id'], 'criticality' => 'high', 'source' => 'csv']);
$erp = Access::saveApp(null, ['name' => 'ERP', 'source' => 'csv']);
$logoCsv = "hesap;yetki;son_giris;durum;eposta\n"
    . "ademir;Ödeme Onayı|Raporlama;" . date('d.m.Y') . ";Aktif;\n"
    . "mkaya;Ödeme Girişi;" . date('d.m.Y', strtotime('-3 days')) . ";Aktif;\n"
    . "fsahin;Kullanıcı;" . date('d.m.Y', strtotime('-200 days')) . ";Aktif;\n"
    . "MUH01;Kullanıcı;;Aktif;oguz@test.local\n"
    . "logo_admin;Sistem Yöneticisi;;Aktif;\n";
test('"|" ile ayrılmış yetkiler ayrı satır olur; tarih hatası satırıyla bildirilir', function () use ($csv, $logoCsv) {
    $rows = Access::fromCsv($csv($logoCsv));
    ok(count($rows) === 6 && $rows[1]['entitlement'] === 'Raporlama');
    throws(fn () => Access::fromCsv($csv("hesap;yetki;son_giris\na;b;dün\n")), 'Satır 2');
});
test('içe aktarma: hesaplar kişiye bağlanır (kullanıcı adı ya da e-posta), eşleşmeyen sahipsiz kalır', function () use ($csv, $logoCsv, $logo, $P) {
    $priv = static fn (string $n): bool => str_contains(mb_strtolower($n), 'yönetici');
    $r = Access::sync($logo, Access::fromCsv($csv($logoCsv)), 'csv', 'logo.csv', str_repeat('b', 64), false, $priv);
    ok($r['added'] === 6 && $r['unmatched'] === 1 && $r['accounts'] === 5, json_encode($r));
    ok((int) Db::value("SELECT person_id FROM accounts WHERE account_name = 'MUH01'") === (int) $P('okurt')['id']);
    ok((int) Db::value("SELECT is_privileged FROM entitlements WHERE name = 'Sistem Yöneticisi'") === 1);
});
test('boş liste reddedilir (tüm erişimleri silmiş sayılmasın)', fn () => throws(fn () => Access::sync($logo, [], 'csv'), 'boş'));
test('kullanılmıyor eşiği: genel ayar ve sistem bazında', function () {
    ok(Access::isDormant(date('Y-m-d', strtotime('-200 days')), null) && !Access::isDormant(date('Y-m-d', strtotime('-30 days')), null));
    ok(Access::isDormant(date('Y-m-d', strtotime('-30 days')), 14) && !Access::isDormant(null, null));
});
$erpCsv = "hesap;yetki\nktas;Satın Alma Onayı\nmkaya;Talep Girişi\nmkaya;Satın Alma Onayı\nfsahin;Talep Girişi\n";
Access::sync($erp, Access::fromCsv($csv($erpCsv)), 'csv');
test('panel sayıları', function () {
    $s = Stats::summary();
    ok($s['orphans'] === 1 && $s['privileged'] === 1 && $s['dormant'] === 1 && $s['apps'] === 2 && $s['leaver_access'] === 0, json_encode($s));
});

echo "\nAyrılan kişiler\n";
test('tam liste: listede olmayan kişi "ayrıldı" olur, erişimi panelde görünür', function () use ($csv, $peopleCsv, $P) {
    $without = implode("\n", array_filter(explode("\n", $peopleCsv), static fn ($l) => !str_contains($l, 'fsahin'))) . "\nSelin Çelik;scelik;selin@test.local;BT;Müdür;;;9\n";
    $r = People::sync(People::fromCsv($csv($without)), 'csv', true, 'p2.csv');
    ok($r['gone'] === 1 && $r['leavers_with_access'] === 1 && $P('fsahin')['status'] === 'leaver' && $P('fsahin')['left_on'] !== null, json_encode($r));
    ok(Stats::summary()['leaver_access'] === 2);
});
test('ayrılmış kişi tekrar listede görünürse yeniden çalışıyor olur', function () use ($P) {
    People::sync([['name' => 'Fatma Şahin', 'username' => 'fsahin', 'email' => 'fatma@test.local', 'status' => 'Çalışıyor']], 'csv', false);
    ok($P('fsahin')['status'] === 'active' && $P('fsahin')['left_on'] === null);
    People::sync([['name' => 'Fatma Şahin', 'username' => 'fsahin', 'email' => 'fatma@test.local', 'status' => 'Ayrıldı']], 'csv', false);
    ok($P('fsahin')['status'] === 'leaver');
});

echo "\nGörev ayrılığı\n";
$ent = static fn (string $name, int $app): int => (int) Db::value('SELECT id FROM entitlements WHERE name = ? AND app_id = ?', [$name, $app]);
test('kural eklenir; aynı yetki iki kez seçilemez, aynı kural iki kez eklenemez', function () use ($ent, $logo, $erp) {
    Sod::create('Ödeme girişi ve onayı', $ent('Ödeme Girişi', $logo), $ent('Ödeme Onayı', $logo), null);
    Sod::create('Satın alma talep ve onay', $ent('Satın Alma Onayı', $erp), $ent('Talep Girişi', $erp), null);
    throws(fn () => Sod::create('x', $ent('Talep Girişi', $erp), $ent('Talep Girişi', $erp), null));
    throws(fn () => Sod::create('x', $ent('Talep Girişi', $erp), $ent('Satın Alma Onayı', $erp), null));
});
test('çakışmalar kişi bazında bulunur', function () use ($P) {
    $c = Sod::conflicts();
    ok(count($c) === 1 && (int) $c[0]['person_id'] === (int) $P('mkaya')['id'], json_encode($c));
});

echo "\nKampanya\n";
$ayse = $mk('ayse@test.local', 'reviewer', 'Ayşe Demir');
$cid = Campaigns::save(null, ['name' => 'Test kampanyası', 'due_on' => date('Y-m-d', strtotime('+7 days')), 'reviewer_mode' => 'manager', 'scope' => 'all'], [$logo, $erp]);
test('son gün geçmişte olamaz, sistem seçilmeli', function () use ($logo) {
    throws(fn () => Campaigns::save(null, ['name' => 'x', 'due_on' => '2020-01-01'], [$logo]), 'bugünden önce');
    throws(fn () => Campaigns::save(null, ['name' => 'x', 'due_on' => date('Y-m-d', strtotime('+1 day'))], []), 'sistem');
});
test('plan: işaretler doğru', function () use ($cid) {
    $plan = Campaigns::plan($cid);
    $by = [];
    foreach ($plan['items'] as $it) {
        $by[$it['account_name'] . '/' . $it['entitlement_name']] = $it['flags'];
    }
    ok(in_array('orphan', $by['logo_admin/Sistem Yöneticisi'], true) && in_array('privileged', $by['logo_admin/Sistem Yöneticisi'], true), json_encode($by));
    ok(in_array('leaver', $by['fsahin/Kullanıcı'], true) && in_array('dormant', $by['fsahin/Kullanıcı'], true));
    ok(in_array('sod', $by['mkaya/Ödeme Girişi'], true) === false && in_array('sod', $by['mkaya/Talep Girişi'], true));
    ok($by['ademir/Raporlama'] === [] && !isset($plan['flags']['new']));
});
test('plan: gözden geçiren yönetici; yöneticisizler sistem sahibine; sahipsiz sistemde atanmamış', function () use ($cid, $ayse, $editor) {
    $plan = Campaigns::plan($cid);
    $rev = [];
    foreach ($plan['items'] as $it) {
        $rev[$it['account_name'] . '/' . $it['entitlement_name']] = [$it['reviewer_user_id'], $it['reviewer_reason'], $it['reviewer_person_id']];
    }
    ok((int) $rev['mkaya/Ödeme Girişi'][0] === (int) $ayse['id'] && $rev['mkaya/Ödeme Girişi'][1] === 'manager', json_encode($rev));
    ok((int) $rev['logo_admin/Sistem Yöneticisi'][0] === (int) $editor['id'] && $rev['logo_admin/Sistem Yöneticisi'][1] === 'owner');
    ok((int) $rev['ademir/Raporlama'][0] === (int) $editor['id']); // yöneticisi yok → Logo sahibi
    ok($rev['ktas/Satın Alma Onayı'][0] === null && $plan['unassigned'] >= 1); // ERP'nin sahibi yok
});
test('sistem sahibi kendi erişimini gözden geçiremez: sahibin yöneticisine gider', function () use ($mk) {
    $own = Access::saveApp(null, ['name' => 'Bordro', 'owner_user_id' => $mk('mehmet@test.local', 'reviewer', 'Mehmet Kaya')['id']]);
    Access::sync($own, [['account' => 'mkaya', 'entitlement' => 'Yönetici', 'person' => '', 'last_login' => '', 'status' => 'active']], 'csv');
    $c = Campaigns::save(null, ['name' => 'Bordro', 'due_on' => date('Y-m-d', strtotime('+1 day')), 'reviewer_mode' => 'owner'], [$own]);
    $it = Campaigns::plan($c)['items'][0];
    ok((int) $it['reviewer_user_id'] === (int) Db::value("SELECT id FROM users WHERE email = 'ayse@test.local'") && $it['reviewer_reason'] === 'escalated', json_encode($it));
    Campaigns::deleteDraft($c);
});
test('kalem karar bekleyerek oluşmalı (veritabanı)', function () use ($cid, $logo) {
    throws(fn () => Db::insert("INSERT INTO review_items (campaign_id, app_id, app_name, account_name, entitlement_name, decision) VALUES (?, ?, 'L', 'a', 'b', 'keep')", [$cid, $logo]), 'karar beklemeli');
});
test('açılış: kalemler oluşur, hesabı olmayan yöneticiye gözden geçiren hesabı ve davet açılır', function () use ($cid) {
    // Oğuz'un yöneticisi Kerem (Teyit hesabı yok).
    Db::exec("UPDATE people SET manager_id = (SELECT id FROM (SELECT id FROM people WHERE username = 'ktas') x) WHERE username = 'okurt'");
    $r = Campaigns::open($cid, true);
    ok($r['items'] === 10 && count($r['created']) === 1 && $r['created'][0]['email'] === 'kerem@test.local' && strlen((string) $r['created'][0]['invite']) === 48, json_encode($r));
    ok(Campaigns::get($cid)['status'] === 'active' && Campaigns::get($cid)['opened_at'] !== null);
    ok(Db::value("SELECT role FROM users WHERE email = 'kerem@test.local'") === 'reviewer');
});
test('açık kampanyanın kapsamı ve sistemleri değiştirilemez (veritabanı)', function () use ($cid) {
    throws(fn () => Db::exec("UPDATE campaigns SET scope = 'privileged' WHERE id = ?", [$cid]));
    throws(fn () => Db::exec('DELETE FROM campaign_apps WHERE campaign_id = ?', [$cid]));
    throws(fn () => Db::exec('DELETE FROM campaigns WHERE id = ?', [$cid]));
    throws(fn () => Db::exec("UPDATE campaigns SET status = 'draft' WHERE id = ?", [$cid]));
});
$item = static fn (string $acc, string $ent) => Db::one('SELECT * FROM review_items WHERE campaign_id = ? AND account_name = ? AND entitlement_name = ?', [$cid, $acc, $ent]);
test('kampanya anındaki kopya değiştirilemez, kalem silinemez (veritabanı)', function () use ($item) {
    $i = $item('mkaya', 'Ödeme Girişi');
    throws(fn () => Db::exec("UPDATE review_items SET entitlement_name = 'x' WHERE id = ?", [$i['id']]), 'değiştirilemez');
    throws(fn () => Db::exec("UPDATE review_items SET flags = 'new' WHERE id = ?", [$i['id']]));
    throws(fn () => Db::exec('DELETE FROM review_items WHERE id = ?', [$i['id']]), 'silinemez');
});
test('yalnızca atanmış gözden geçiren karar verir (uygulama ve veritabanı)', function () use ($item, $editor, $ayse) {
    $i = $item('mkaya', 'Ödeme Girişi');
    throws(fn () => Campaigns::decide([$i['id']], 'keep', null, $editor), 'size atanmış');
    throws(fn () => Db::exec("UPDATE review_items SET decision = 'keep', decided_by = ? WHERE id = ?", [$editor['id'], $i['id']]), 'atanmış');
    ok(Campaigns::decide([$i['id']], 'keep', null, $ayse) === 1);
    ok($item('mkaya', 'Ödeme Girişi')['decided_at'] !== null);
});
test('riskli kalem gerekçesiz korunamaz (uygulama ve veritabanı); gerekçeyle korunur', function () use ($item, $editor) {
    $i = $item('logo_admin', 'Sistem Yöneticisi');
    throws(fn () => Campaigns::decide([$i['id']], 'keep', 'ok', $editor), 'gerekçe');
    throws(fn () => Db::exec("UPDATE review_items SET decision = 'keep', decided_by = ? WHERE id = ?", [$editor['id'], $i['id']]), 'gerekçe');
    Campaigns::decide([$i['id']], 'keep', 'Yedekleme yazılımının servis hesabı', $editor);
    ok($item('logo_admin', 'Sistem Yöneticisi')['decision'] === 'keep');
});
test('"kaldırılsın" kaldırma takibini açar; geri alınca kapanır', function () use ($item, $ayse) {
    $i = $item('fsahin', 'Kullanıcı');
    Campaigns::decide([$i['id']], 'revoke', null, $ayse);
    ok($item('fsahin', 'Kullanıcı')['remediation'] === 'open');
    Campaigns::decide([$i['id']], 'pending', null, $ayse);
    ok($item('fsahin', 'Kullanıcı')['remediation'] === 'none' && $item('fsahin', 'Kullanıcı')['decided_by'] === null);
    Campaigns::decide([$i['id']], 'revoke', 'Ayrıldı', $ayse);
});
test('kişi kendi erişimini gözden geçiremez (veritabanı)', function () use ($item) {
    $i = $item('mkaya', 'Talep Girişi');
    throws(fn () => Db::exec("UPDATE review_items SET reviewer_user_id = (SELECT id FROM users WHERE email = 'mehmet@test.local') WHERE id = ?", [$i['id']]), 'kendi');
});
test('yeniden atama kararı sıfırlar', function () use ($item, $ayse) {
    $i = $item('ktas', 'Satın Alma Onayı');
    ok(Campaigns::reassign([$i['id']], (int) $ayse['id']) === 1);
    $j = $item('ktas', 'Satın Alma Onayı');
    ok((int) $j['reviewer_user_id'] === (int) $ayse['id'] && $j['reviewer_reason'] === 'assigned' && $j['decision'] === 'pending');
});
test('kampanya istatistikleri', function () use ($cid) {
    $s = Campaigns::stats($cid);
    ok($s['total'] === 10 && $s['keep_n'] === 2 && $s['revoke_n'] === 1 && $s['rem_open'] === 1 && $s['f_leaver'] === 2, json_encode($s));
});
test('gözden geçirenin listesi kişiye göre gruplu', function () use ($ayse) {
    $all = Campaigns::myQueue((int) $ayse['id'], 'all');
    $pending = Campaigns::myQueue((int) $ayse['id']);
    ok(count($all) >= 2 && array_sum(array_map(static fn ($g) => count($g['items']), $all)) > array_sum(array_map(static fn ($g) => count($g['items']), $pending)));
});
test('son gün uzatılır, geriye alınamaz', function () use ($cid) {
    Campaigns::extend($cid, date('Y-m-d', strtotime('+10 days')));
    throws(fn () => Campaigns::extend($cid, date('Y-m-d', strtotime('+2 days'))), 'sonra olmalı');
});
test('hatırlatma: e-posta kapalıyken atlanır, aynı gün tekrar yazılmaz', function () use ($cid) {
    Db::exec('UPDATE campaigns SET due_on = ? WHERE id = ?', [date('Y-m-d', strtotime('+3 days')), $cid]);
    $a = Notify::reminders();
    $b = Notify::reminders();
    ok($a['skipped'] >= 1 && $a['sent'] === 0 && $b['skipped'] === 0, json_encode([$a, $b]));
});
test('kapanış: kararlar donar, kapalı kampanya değiştirilemez', function () use ($cid, $item, $ayse) {
    $s = Campaigns::close($cid);
    ok($s['pending'] > 0 && Campaigns::get($cid)['closed_at'] !== null);
    throws(fn () => Campaigns::decide([$item('mkaya', 'Talep Girişi')['id']], 'keep', 'x', $ayse), 'açık değil');
    throws(fn () => Db::exec("UPDATE campaigns SET name = 'x' WHERE id = ?", [$cid]));
    throws(fn () => Db::exec("UPDATE review_items SET decision = 'keep' WHERE campaign_id = ?", [$cid]));
});
test('elle kaldırma bildirimi: yalnızca sahip ya da sorumlu, not zorunlu', function () use ($item, $ayse, $editor) {
    $i = $item('fsahin', 'Kullanıcı');
    throws(fn () => Campaigns::markRemoved((int) $i['id'], 'kapatıldı', $ayse), 'sistem sahibi');
    throws(fn () => Db::exec("UPDATE review_items SET remediation = 'done_manual', remediated_by = ? WHERE id = ?", [$editor['id'], $i['id']]), 'ne yapıldığını');
    Campaigns::markRemoved((int) $i['id'], 'Hesap kapatıldı, iş kaydı 12', $editor);
    ok($item('fsahin', 'Kullanıcı')['remediation'] === 'done_manual');
});
test('sonraki erişim listesinde görünmeyen erişim "doğrulandı" olur; geri alınamaz', function () use ($csv, $logoCsv, $logo, $item) {
    $next = implode("\n", array_filter(explode("\n", $logoCsv), static fn ($l) => !str_starts_with($l, 'fsahin'))) . "\n";
    $r = Access::sync($logo, Access::fromCsv($csv($next)), 'csv', 'logo2.csv');
    ok($r['removed'] === 1 && $r['verified'] === 1, json_encode($r));
    $i = $item('fsahin', 'Kullanıcı');
    ok($i['remediation'] === 'verified' && $i['remediated_at'] !== null && str_contains((string) $i['remediation_note'], $r['code']));
    throws(fn () => Db::exec("UPDATE review_items SET remediation = 'done_manual' WHERE id = ?", [$i['id']]), 'geri alınamaz');
});
test('kaldırılan erişim geri gelirse yeniden eklenir', function () use ($csv, $logoCsv, $logo) {
    $r = Access::sync($logo, Access::fromCsv($csv($logoCsv)), 'csv', 'logo3.csv');
    ok($r['added'] === 1 && str_contains(implode(',', $r['added_list']), 'yeniden'));
});
test('içe aktarma geçmişi silinemez (veritabanı)', fn () => throws(fn () => Db::exec('DELETE FROM imports'), 'silinemez'));
test('sonraki kampanyada önceki kampanyada olmayan erişim "yeni" işaretlenir', function () use ($logo, $csv) {
    Access::sync($logo, Access::fromCsv($csv("hesap;yetki\nademir;Ödeme Onayı\nyeni.hesap;Raporlama\n")), 'csv');
    $c = Campaigns::save(null, ['name' => 'Sonraki', 'due_on' => date('Y-m-d', strtotime('+3 days'))], [$logo]);
    $flags = array_column(array_map(static fn ($i) => ['k' => $i['account_name'], 'f' => implode(',', $i['flags'])], Campaigns::plan($c)['items']), 'f', 'k');
    ok(!str_contains($flags['ademir'], 'new') && str_contains($flags['yeni.hesap'], 'new'), json_encode($flags));
    Campaigns::deleteDraft($c);
});

echo "\nDavet ve parola\n";
test('davet: tek kullanımlık, yalnızca özeti saklanır, 12 karakter kuralı', function () use ($mk) {
    $u = $mk('davet@test.local', 'reviewer');
    $t = Users::invite((int) $u['id']);
    ok((int) Db::value('SELECT COUNT(*) FROM invites WHERE token_hash = ?', [hash('sha256', $t)]) === 1 && !Db::value('SELECT 1 FROM invites WHERE token_hash = ?', [$t]));
    throws(fn () => Users::acceptInvite($t, 'kisa', 'kisa'), '12');
    throws(fn () => Users::acceptInvite($t, 'uzun-bir-parola-1', 'uzun-bir-parola-2'), 'eşleşmiyor');
    Users::acceptInvite($t, 'uzun-bir-parola-1', 'uzun-bir-parola-1');
    ok(password_verify('uzun-bir-parola-1', (string) Db::value('SELECT password_hash FROM users WHERE id = ?', [$u['id']])));
    ok(Users::inviteUser($t) === null);
    throws(fn () => Users::acceptInvite($t, 'uzun-bir-parola-1', 'uzun-bir-parola-1'), 'süresi');
});
test('yeni davet eskisini geçersiz kılar; süresi dolan kullanılamaz', function () use ($mk) {
    $u = $mk('davet2@test.local', 'reviewer');
    $a = Users::invite((int) $u['id']);
    $b = Users::invite((int) $u['id']);
    ok(Users::inviteUser($a) === null && Users::inviteUser($b) !== null);
    Db::exec('UPDATE invites SET expires_at = NOW() - INTERVAL 1 MINUTE WHERE user_id = ?', [$u['id']]);
    ok(Users::inviteUser($b) === null);
});

echo "\nActive Directory / LDAP (sahte dizin)\n";
Config::set('ldap.enabled', true);
Config::set('ldap.role_map', ['CN=Teyit-Sorumlu,OU=Gruplar,DC=t,DC=local' => 'editor', 'CN=Teyit-Denetci,OU=Gruplar,DC=t,DC=local' => 'viewer']);
$dn = static fn (string $cn): string => "CN=$cn,OU=Personel,DC=t,DC=local";
Ldap::use(new FakeDirectory([
    'zarslan' => ['password' => 'p@ss', 'dn' => $dn('Zeynep Arslan'), 'email' => 'zeynep@test.local', 'name' => 'Zeynep Arslan', 'groups' => ['CN=Teyit-Denetci,OU=Gruplar,DC=t,DC=local', 'cn=teyit-sorumlu, ou=gruplar, dc=t, dc=local']],
    'grupsuz' => ['password' => 'p@ss', 'dn' => $dn('Grupsuz'), 'email' => 'grupsuz@test.local', 'name' => 'Grupsuz', 'groups' => []],
    'ayse' => ['password' => 'p@ss', 'dn' => $dn('Ayşe'), 'email' => 'ayse@test.local', 'name' => 'Ayşe', 'groups' => []],
]));
test('dizin girişi: en yüksek rol verilir, DN büyük/küçük harf ve boşluk duyarsız', function () {
    $u = Ldap::login('zarslan', 'p@ss');
    ok($u !== null && $u['role'] === 'editor' && $u['auth_source'] === 'ldap');
    ok(Ldap::login('zarslan', 'yanlis') === null);
});
test('grubu olmayan yeni kişi giremez; aynı e-postalı yerel hesap dizinle ele geçirilemez', function () {
    ok(Ldap::login('grupsuz', 'p@ss') === null && !Db::value("SELECT 1 FROM users WHERE email = 'grupsuz@test.local'"));
    ok(Ldap::login('ayse', 'p@ss') === null);
});
test('grubundan çıkarılan dizin kullanıcısı gözden geçiren rolüne iner', function () use ($dn) {
    Ldap::use(new FakeDirectory(['zarslan' => ['password' => 'p@ss', 'dn' => $dn('Zeynep Arslan'), 'email' => 'zeynep@test.local', 'name' => 'Zeynep Arslan', 'groups' => []]]));
    ok(Ldap::login('zarslan', 'p@ss')['role'] === 'reviewer');
});
test('dizine ulaşılamazsa giriş "ldap_down" döner', function () {
    Ldap::use(new FakeDirectory([], [], true));
    ok(Auth::attempt('zarslan', 'p@ss') === 'ldap_down');
});
test('dizin eşitlemesi: kişiler, yönetici DN ile, kapalı hesap; gruplar "Active Directory" sistemi olur', function () use ($dn, $P) {
    Config::set('ldap.sync_people', true);
    Config::set('ldap.sync_groups', true);
    Config::set('ldap.group_base', 'OU=Gruplar,DC=t,DC=local');
    $g = static fn (string $cn): string => "CN=$cn,OU=Gruplar,DC=t,DC=local";
    Ldap::use(new FakeDirectory([], [
        ['dn' => $dn('Hakan'), 'username' => 'hyildiz', 'email' => 'hakan@test.local', 'name' => 'Hakan Yıldız', 'manager_dn' => '', 'disabled' => false, 'groups' => [$g('Domain Admins')], 'last_login' => '2026-12-01 09:00:00'],
        ['dn' => $dn('Ece'), 'username' => 'etunc', 'email' => 'ece@test.local', 'name' => 'Ece Tunç', 'manager_dn' => $dn('Hakan'), 'disabled' => false, 'groups' => [$g('Muhasebe'), 'CN=Disarida,OU=Baska,DC=t,DC=local']],
        ['dn' => $dn('Eski'), 'username' => 'eski', 'email' => 'eski@test.local', 'name' => 'Eski Personel', 'manager_dn' => $dn('Hakan'), 'disabled' => true, 'groups' => [$g('Muhasebe')]],
    ]));
    $r = Sync::run('ldap');
    ok($r['status'] === 'ok', $r['summary']);
    ok((int) $P('etunc')['manager_id'] === (int) $P('hyildiz')['id'] && $P('eski')['status'] === 'disabled' && $P('hyildiz')['source'] === 'ldap');
    $app = Access::appByName('Active Directory');
    ok($app !== null && (int) Db::value('SELECT COUNT(*) FROM accounts WHERE app_id = ? AND removed_at IS NULL', [$app['id']]) === 3);
    ok((int) Db::value("SELECT is_privileged FROM entitlements WHERE app_id = ? AND name = 'Domain Admins'", [$app['id']]) === 1);
    ok($P('ademir')['status'] === 'active'); // CSV'den gelen kişilere dizin eşitlemesi dokunmaz
});
test('dizine ulaşılamazsa eşitleme hiçbir şeyi değiştirmez ve kaydedilir', function () use ($P) {
    Ldap::use(new FakeDirectory([], [], true));
    $r = Sync::run('ldap');
    ok($r['status'] === 'failed' && $P('etunc')['status'] === 'active');
    ok(Db::value("SELECT status FROM sync_runs WHERE source = 'ldap' ORDER BY id DESC LIMIT 1") === 'failed');
});
Config::set('ldap.enabled', false);
Config::set('ldap.sync_people', false);
Config::set('ldap.sync_groups', false);
Ldap::use(null);

echo "\nGLPI (sahte istemci)\n";
test('GLPI eşitlemesi: profil (birim) yetki olur, Super-Admin ayrıcalıklı, hesap e-postayla eşleşir', function () use ($P) {
    Config::set('glpi.enabled', true);
    Glpi::use(new FakeGlpi(
        [['id' => 2, 'login' => 'glpi', 'name' => 'glpi', 'email' => '', 'is_active' => true, 'last_login' => '2025-01-01 10:00:00'],
         ['id' => 7, 'login' => 'ademir.glpi', 'name' => 'Ayşe', 'email' => 'ayse@test.local', 'is_active' => true, 'last_login' => null],
         ['id' => 9, 'login' => 'kapali', 'name' => 'K', 'email' => '', 'is_active' => false]],
        [['users_id' => 2, 'profile' => 'Super-Admin', 'entity' => 'Kök birim'], ['users_id' => 7, 'profile' => 'Self-Service', 'entity' => 'Kök birim'],
         ['users_id' => 9, 'profile' => 'Technician', 'entity' => ''], ['users_id' => 99, 'profile' => 'Admin', 'entity' => '']]));
    $r = Sync::run('glpi');
    ok($r['status'] === 'ok', $r['summary']);
    $app = Access::appByName('GLPI');
    $acc = Db::all('SELECT c.account_name, c.person_id, c.account_status, e.name, e.is_privileged FROM accounts c JOIN entitlements e ON e.id = c.entitlement_id WHERE c.app_id = ? ORDER BY c.account_name', [$app['id']]);
    ok(count($acc) === 3 && $acc[0]['name'] === 'Self-Service (Kök birim)' && (int) $acc[0]['person_id'] === (int) $P('ademir')['id'], json_encode($acc));
    ok((int) $acc[1]['is_privileged'] === 1 && $acc[1]['person_id'] === null && $acc[2]['account_status'] === 'disabled');
});
test('GLPI boş dönerse hiçbir erişim kaldırılmaz', function () {
    Glpi::use(new FakeGlpi([], []));
    ok(Sync::run('glpi')['status'] === 'failed' && (int) Db::value("SELECT COUNT(*) FROM accounts c JOIN apps a ON a.id = c.app_id WHERE a.name = 'GLPI' AND c.removed_at IS NULL") === 3);
});
Config::set('glpi.enabled', false);
Glpi::use(null);

// ------------------------------------------------------------------ Tanıtım verisi ve sayfalar
echo "\nTanıtım verisi\n";
reset_db();
test('tanıtım verisi boş veritabanına yüklenir', function () {
    $r = Demo::run('demo-parola-123');
    ok($r['apps'] === 6 && $r['items'] > 80, json_encode($r));
    ok((int) Db::value("SELECT COUNT(*) FROM campaigns WHERE status = 'closed'") === 1 && (int) Db::value("SELECT COUNT(*) FROM campaigns WHERE status = 'active'") === 1);
    ok((int) Db::value("SELECT COUNT(*) FROM review_items WHERE remediation = 'verified'") >= 2);
    ok((int) Db::value("SELECT COUNT(*) FROM review_items WHERE remediation = 'done_manual'") >= 1);
    $s = Stats::summary();
    ok($s['leaver_access'] > 0 && $s['orphans'] > 0 && $s['sod'] > 0, json_encode($s));
});
test('tanıtım verisi ikinci kez yüklenmez', fn () => throws(fn () => Demo::run('demo-parola-123'), 'kayıt var'));

echo "\nSayfalar (duman testi)\n";
// Yol dosyaları kendi değişkenlerini tanımlar; testin değişkenlerini ezmesinler.
$routes = (static function (): array {
    $r = require __DIR__ . '/../src/routes.php';
    foreach (glob(__DIR__ . '/../src/routes/*.php') as $file) {
        $r = array_merge($r, require $file);
    }
    return $r;
})();
$open = static function (string $p) use ($routes): string {
    [$path, $q] = array_pad(explode('?', $p, 2), 2, '');
    $_GET = [];
    parse_str($q, $_GET);
    try {
        foreach ($routes as [$m, $pattern, $handler]) {
            if ($m === 'GET' && preg_match('#^' . $pattern . '$#u', $path, $match)) {
                return (string) $handler(...array_filter($match, 'is_string', ARRAY_FILTER_USE_KEY));
            }
        }
    } finally {
        $_GET = [];
    }
    throw new \RuntimeException("Yol yok: $path");
};
$u = static fn (string $email): array => Db::one('SELECT * FROM users WHERE email = ?', [$email]);
$active = Db::one("SELECT * FROM campaigns WHERE status = 'active'");
$closed = Db::one("SELECT * FROM campaigns WHERE status = 'closed'");
Auth::actAs($u('selin.celik@ornek.local'));
$draft = Campaigns::get(Campaigns::save(null, ['name' => 'Taslak', 'due_on' => date('Y-m-d', strtotime('+5 days'))], [(int) Db::value('SELECT MIN(id) FROM apps')]));
$app = (int) Db::value("SELECT id FROM apps WHERE name = 'Muhasebe (Logo Tiger)'");
$person = (int) Db::value("SELECT id FROM people WHERE username = 'elif.polat'");
$reviewer = (int) Db::value('SELECT reviewer_user_id FROM review_items WHERE campaign_id = ? AND reviewer_user_id IS NOT NULL LIMIT 1', [$active['id']]);
$_SESSION['invite_links'] = [['name' => 'Ali', 'email' => 'ali@x', 'url' => 'https://teyit.test/set-password/' . str_repeat('a', 48)]];
$tok = '0123456789abcdef0123456789abcdef';
file_put_contents(data_dir('pending') . "/$tok.csv", "ad_soyad;kullanici_adi;yonetici\nYeni Kişi;yeni.kisi;ayse.demir\nAyşe Demir;ayse.demir;\n");
$tok2 = 'abcdef0123456789abcdef0123456789';
file_put_contents(data_dir('pending') . "/$tok2.csv", "hesap;yetki\nayse.demir;Raporlama\nyeni;Ödeme Onayı\n");
$_SESSION['upload_pending'] = [
    $tok => ['kind' => 'people', 'name' => 'p.csv', 'sha' => str_repeat('c', 64), 'full' => false, 'path' => data_dir('pending') . "/$tok.csv", 'user' => Auth::id()],
    $tok2 => ['kind' => 'access', 'app' => $app, 'name' => 'a.csv', 'sha' => str_repeat('d', 64), 'path' => data_dir('pending') . "/$tok2.csv", 'user' => Auth::id()],
];
$pages = ['/', '/setup', '/people', '/people?flag=leaver_access', '/people?flag=no_manager&q=a', "/people/$person", '/people/import', "/people/import/$tok",
    '/apps', '/apps/new', "/apps/$app", "/apps/$app?flag=orphan", "/apps/$app?flag=dormant&q=a", "/apps/$app/edit", "/apps/$app/import", "/apps/$app/import/$tok2",
    '/access', '/access?flag=leaver', '/access?flag=privileged&app=' . $app,
    '/campaigns', '/campaigns/new', "/campaigns/{$active['code']}", "/campaigns/{$active['code']}?decision=pending&flag=risky", "/campaigns/{$active['code']}?reviewer=none",
    "/campaigns/{$active['code']}?reviewer=$reviewer&app=$app", "/campaigns/{$closed['code']}", "/campaigns/{$draft['code']}", "/campaigns/{$draft['code']}/edit",
    "/campaigns/{$active['code']}/report", "/campaigns/{$closed['code']}/report",
    '/reviews', '/reviews?show=all', '/remediation', '/remediation?state=done_manual', '/sod', '/integrations', '/users', '/settings', '/audit', '/me/security'];
foreach ($pages as $p) {
    test("GET $p", function () use ($open, $p) {
        $html = $open($p);
        ok(str_contains($html, '</html>') && !str_contains($html, 'Warning:') && !str_contains($html, 'Deprecated:'), 'sayfa eksik ya da uyarı içeriyor');
    });
}
test('davet bağlantıları bir kez gösterilir', function () use ($open) {
    $_SESSION['invite_links'] = [['name' => 'Ali', 'email' => 'ali@x', 'url' => 'https://teyit.test/set-password/x']];
    ok(str_contains($open('/'), 'set-password/x') && !str_contains($open('/'), 'set-password/x'));
});
test('önizleme sayfaları hiçbir şey kaydetmez', fn () => ok((int) Db::value("SELECT COUNT(*) FROM people WHERE username = 'yeni.kisi'") === 0));
test('statik dosya klasörü uygulama yollarıyla çakışmaz', function () use ($routes) {
    foreach ($routes as [, $pattern]) {
        ok(!str_starts_with(ltrim($pattern, '#~^'), '/static'), "yol /static ile başlıyor: $pattern");
    }
});
test('bilinmeyen kampanya 404', fn () => throws(fn () => $open('/campaigns/KMP-2026-9999'), 'bulunamadı'));
test('parola belirleme sayfası: geçersiz bağlantıda uyarı', fn () => ok(str_contains($open('/set-password/' . str_repeat('b', 48)), 'geçersiz')));

Auth::actAs($u('ayse.demir@ornek.local'));
test('gözden geçiren kendi listesini görür', function () use ($open) {
    $html = $open('/reviews?show=all');
    ok(str_contains($html, 'Gözden geçirmelerim') && str_contains($html, 'name="one_'));
});
test('gözden geçiren kişileri, kampanyaları ve ayarları göremez', function () use ($open, $active) {
    foreach (['/people', '/campaigns', "/campaigns/{$active['code']}", '/settings', '/access'] as $p) {
        throws(fn () => $open($p));
    }
});
test('sistem sahibi kendi sistemlerinin kaldırma listesini görür', fn () => ok(str_contains($open('/remediation'), 'Muhasebe (Logo Tiger)')));
Auth::actAs($u('ic.denetim@ornek.local'));
test('denetçi her şeyi görür, değiştiremez', function () use ($open, $active, $app) {
    ok(str_contains($open("/campaigns/{$active['code']}"), '</html>') && str_contains($open('/people'), '</html>'));
    ok(str_contains($open('/audit'), 'Denetim izi'));
    foreach (['/campaigns/new', "/apps/$app/edit", '/people/import', '/users', '/integrations', '/settings'] as $p) {
        throws(fn () => $open($p));
    }
});

$post = static function (string $p, array $data) use ($routes): void {
    $_POST = $data;
    try {
        foreach ($routes as [$m, $pattern, $handler]) {
            if ($m === 'POST' && preg_match('#^' . $pattern . '$#u', $p, $match)) {
                try {
                    $handler(...array_filter($match, 'is_string', ARRAY_FILTER_USE_KEY));
                } catch (\RuntimeException $e) {
                    if (!str_starts_with($e->getMessage(), 'Yönlendirme')) {
                        throw $e;
                    }
                }
                return;
            }
        }
        throw new \RuntimeException("Yol yok: $p");
    } finally {
        $_POST = [];
    }
};
Auth::actAs($u('selin.celik@ornek.local'));
test('yönetici başkasının iki aşamalı doğrulamasını sıfırlar, kendisininkini sıfırlayamaz', function () use ($post, $u) {
    $z = $u('zeynep.arslan@ornek.local');
    $me = $u('selin.celik@ornek.local');
    Db::exec("UPDATE users SET totp_enabled = 1, totp_secret = 'ABCDEFGHIJKLMNOP' WHERE id IN (?, ?)", [$z['id'], $me['id']]);
    $post("/users/{$z['id']}/2fa-reset", []);
    $post("/users/{$me['id']}/2fa-reset", []);
    ok((int) $u('zeynep.arslan@ornek.local')['totp_enabled'] === 0 && $u('zeynep.arslan@ornek.local')['totp_secret'] === null);
    ok((int) $u('selin.celik@ornek.local')['totp_enabled'] === 1);
    ok((bool) Db::value("SELECT 1 FROM audit_log WHERE action = 'user.2fa_reset' AND entity_id = ?", [(string) $z['id']]));
    Db::exec('UPDATE users SET totp_enabled = 0, totp_secret = NULL WHERE id = ?', [$me['id']]);
    $_SESSION['flash'] = [];
});

@unlink(data_dir('pending') . "/$tok.csv");
@unlink(data_dir('pending') . "/$tok2.csv");
array_map('unlink', glob("$tmp/*") ?: []);
@rmdir($tmp);
echo "\n" . ($failed ? "\033[31m$failed başarısız\033[0m, " : '') . "$passed başarılı\n";
exit($failed ? 1 : 0);
