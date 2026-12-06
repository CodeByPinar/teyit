<?php
declare(strict_types=1);

const TEYIT_VERSION = '0.1.0';
const TEYIT_ROOT = __DIR__ . '/..';

spl_autoload_register(static function (string $class): void {
    // Aynı dosyada duran yardımcı sınıflar.
    static $shared = ['Directory' => 'Ldap', 'LdapDirectory' => 'Ldap', 'FakeDirectory' => 'Ldap', 'Smtp' => 'Mailer',
        'GlpiClient' => 'Glpi', 'GlpiHttp' => 'Glpi', 'FakeGlpi' => 'Glpi'];
    if (str_starts_with($class, 'Teyit\\')) {
        $name = substr($class, strlen('Teyit\\'));
        $file = __DIR__ . '/' . str_replace('\\', '/', $shared[$name] ?? $name) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

require __DIR__ . '/helpers.php';

date_default_timezone_set('Europe/Istanbul');
mb_internal_encoding('UTF-8');

\Teyit\Config::load();
