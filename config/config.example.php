<?php
// Teyit yapılandırması.
// Sunucuda bu dosya /etc/teyit/config.php olarak durur (depoda DEĞİL),
// sahibi root:teyit, izinleri 640. Farklı bir yol için TEYIT_CONFIG
// ortam değişkenini kullanın. install.sh bu dosyayı kendisi üretir.

return [
    // Uygulamanın kullandığı hesap: yalnızca SELECT/INSERT/UPDATE/DELETE.
    'db' => [
        'dsn'  => 'mysql:host=localhost;dbname=teyit;charset=utf8mb4',
        'user' => 'teyit_app',
        'pass' => 'DEGISTIR',
    ],

    // Yalnızca bin/migrate.php kullanır: tablo ve tetikleyici oluşturabilir.
    'db_migrate' => [
        'dsn'  => 'mysql:host=localhost;dbname=teyit;charset=utf8mb4',
        'user' => 'teyit_migrate',
        'pass' => 'DEGISTIR',
    ],

    // HTTPS arkasında true olmalı (oturum çerezi yalnızca HTTPS ile gider).
    'secure_cookies' => true,

    // Uygulamanın yazabildiği dizin: bekleyen yüklemeler ve içe aktarılan
    // dosyaların sıkıştırılmış kopyaları (kanıt).
    'data_dir' => '/var/lib/teyit',

    // E-postalardaki bağlantılar için uygulamanın adresi.
    'base_url' => 'https://teyit.kurum.local',

    // E-posta (kampanya bildirimi, hatırlatma, parola belirleme bağlantısı).
    // transport: smtp | log (yalnızca günlüğe yazar) | off
    'mail' => [
        'transport'  => 'off',
        'host'       => 'smtp.kurum.local',
        'port'       => 587,
        'encryption' => 'starttls',      // starttls | tls (465) | none
        'username'   => '',
        'password'   => '',
        'from'       => 'teyit@kurum.local',
        'from_name'  => 'Teyit',
        'verify_peer'=> true,
    ],

    // Active Directory / LDAP. Ayrıntı: src/Ldap.php başındaki açıklama.
    'ldap' => [
        'enabled'       => false,
        'uri'           => 'ldaps://dc1.kurum.local',
        'base_dn'       => 'DC=kurum,DC=local',
        'bind_dn'       => 'CN=svc-teyit,OU=Servis,DC=kurum,DC=local',
        'bind_password' => '',
        'role_map'      => [
            // 'CN=Teyit-Yonetici,OU=Gruplar,DC=kurum,DC=local' => 'admin',
            // 'CN=Teyit-Sorumlu,OU=Gruplar,DC=kurum,DC=local'  => 'editor',
            // 'CN=Teyit-Denetci,OU=Gruplar,DC=kurum,DC=local'  => 'viewer',
        ],
        'sync_people'   => false,
        'people_base'   => 'OU=Personel,DC=kurum,DC=local',
        'sync_groups'   => false,
        'group_base'    => 'OU=Gruplar,DC=kurum,DC=local',
    ],

    // GLPI REST API (salt okunur). Ayrıntı: src/Glpi.php.
    'glpi' => [
        'enabled'    => false,
        'url'        => 'https://glpi.kurum.local/apirest.php',
        'app_token'  => '',
        'user_token' => '',
        'privileged_profiles' => ['Super-Admin', 'Admin'],
    ],

    // Hata ayrıntılarını ekrana bas. Üretimde false.
    'debug' => false,
];
