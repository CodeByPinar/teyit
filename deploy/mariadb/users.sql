-- install.sh tarafından şablon olarak kullanılır (__..__ alanları doldurulur).
--
-- İKİ AYRI HESAP:
--   teyit_migrate : şema ve tetikleyici kurar. Yalnızca bin/migrate.php kullanır.
--   teyit_app     : uygulamanın kendisi. Yalnızca veri okur/yazar.
--
-- Kampanya kopyalarını, gözden geçirme kararlarını, içe aktarma geçmişini ve
-- denetim izini koruyan tetikleyicileri uygulama hesabı silemez ya da
-- değiştiremez; uygulama ele geçirilse bile bu kayıtlar sessizce değiştirilemez.

CREATE DATABASE IF NOT EXISTS __DB_NAME__ CHARACTER SET utf8mb4 COLLATE utf8mb4_turkish_ci;

CREATE USER IF NOT EXISTS 'teyit_migrate'@'localhost' IDENTIFIED BY '__MIGRATE_PASS__';
GRANT CREATE, ALTER, DROP, INDEX, REFERENCES, TRIGGER, SELECT, INSERT, UPDATE, DELETE
   ON __DB_NAME__.* TO 'teyit_migrate'@'localhost';

CREATE USER IF NOT EXISTS 'teyit_app'@'localhost' IDENTIFIED BY '__APP_PASS__';
GRANT SELECT, INSERT, UPDATE, DELETE ON __DB_NAME__.* TO 'teyit_app'@'localhost';

FLUSH PRIVILEGES;
