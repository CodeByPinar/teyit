<?php
declare(strict_types=1);

// Tanıtım verisi yükler (yalnızca boş kuruluma):
//   php bin/seed-demo.php [parola]
// Parola verilmezse rastgele üretilir ve ekrana yazılır.

require __DIR__ . '/../src/bootstrap.php';

use Teyit\Demo;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
$pass = $argv[1] ?? rtrim(strtr(base64_encode(random_bytes(12)), '+/', 'Kx'), '=');
if (strlen($pass) < 12) {
    fwrite(STDERR, "Parola en az 12 karakter olmalı.\n");
    exit(2);
}
try {
    $r = Demo::run($pass);
} catch (\DomainException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
echo "Tanıtım verisi yüklendi: {$r['people']} kişi, {$r['apps']} sistem, {$r['access']} erişim, açık kampanyada {$r['items']} kalem.\n";
echo "Giriş (hepsinin parolası aynı):\n";
echo "  selin.celik@ornek.local    Yönetici\n";
echo "  zeynep.arslan@ornek.local  Erişim sorumlusu\n";
echo "  ayse.demir@ornek.local     Gözden geçiren (Muhasebe müdürü, Logo sahibi)\n";
echo "  ic.denetim@ornek.local     Denetçi (salt okunur)\n";
echo "Parola: $pass\n";
