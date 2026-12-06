<?php
// Test yapılandırması. Ortam değişkenleriyle ezilebilir (CI).
$host = getenv('TEYIT_TEST_DB_HOST') ?: '127.0.0.1';
$port = getenv('TEYIT_TEST_DB_PORT') ?: '3306';
$dsn = "mysql:host=$host;port=$port;dbname=teyit_test;charset=utf8mb4";

return [
    'db'         => ['dsn' => $dsn, 'user' => 'teyit_test_app', 'pass' => getenv('TEYIT_TEST_APP_PASS') ?: 'app-test-pass'],
    'db_migrate' => ['dsn' => $dsn, 'user' => 'teyit_test_migrate', 'pass' => getenv('TEYIT_TEST_MIGRATE_PASS') ?: 'migrate-test-pass'],
    'data_dir' => getenv('TEYIT_TEST_DATA_DIR') ?: sys_get_temp_dir() . '/teyit-test-data',
    'base_url' => 'https://teyit.test',
    'mail' => ['transport' => 'off'],
    'secure_cookies' => false,
    'debug' => true,
];
