<?php
declare(strict_types=1);

// Günlük işler (teyit-daily.timer, her gün 06:30):
//  - Dizin ve GLPI eşitlemesi (açıksa)
//  - Kampanya hatırlatma e-postaları
//  - Süresi dolmuş bekleyen yüklemelerin silinmesi

require __DIR__ . '/../src/bootstrap.php';

use Teyit\Glpi;
use Teyit\Ldap;
use Teyit\Notify;
use Teyit\Sync;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$exit = 0;
foreach (['ldap' => Ldap::syncEnabled(), 'glpi' => Glpi::enabled()] as $source => $on) {
    if ($on) {
        $r = Sync::run($source);
        echo $r['summary'], "\n";
        if ($r['status'] !== 'ok') {
            $exit = 1;
        }
    }
}

$m = Notify::reminders();
echo "Hatırlatma: {$m['sent']} gönderildi, {$m['failed']} başarısız, {$m['skipped']} atlandı (e-posta kapalı).\n";

$old = 0;
foreach (glob(data_dir('pending') . '/*.csv') ?: [] as $f) {
    if (filemtime($f) < time() - 86400 && @unlink($f)) {
        $old++;
    }
}
if ($old) {
    echo "$old bekleyen yükleme silindi.\n";
}
exit($exit);
