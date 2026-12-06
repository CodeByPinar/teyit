#!/usr/bin/env bash
# Teyit — Ubuntu Server 24.04 LTS kurulum betiği.
#
# Temiz bir Ubuntu 24.04 üzerinde Nginx + PHP-FPM 8.3 + MariaDB kurar,
# Teyit'i /opt/teyit altına yerleştirir ve ilk yönetici hesabını açar.
# İdempotenttir: tekrar çalıştırmak mevcut kurulumu bozmaz, yalnızca
# kodu günceller ve bekleyen migration'ları uygular.
#
# Kullanım (depo klasöründen):
#   sudo ./deploy/install.sh --domain teyit.kurum.local --admin-email ben@kurum.local
#
# Seçenekler:
#   --domain ADI         Nginx server_name (varsayılan: sunucunun adı)
#   --admin-email E      İlk yönetici (yalnızca ilk kurulumda)
#   --admin-name "AD"    İlk yöneticinin adı (varsayılan: Yönetici)
#   --demo               Yönetici yerine demo verisini yükle (sunum için)
#   --no-tls             Kendinden imzalı sertifika üretme, yalnızca HTTP
#   --no-firewall        UFW'ye dokunma

set -euo pipefail

APP_DIR=/opt/teyit
CONF_DIR=/etc/teyit
DATA_DIR=/var/lib/teyit
BACKUP_DIR=/var/backups/teyit
APP_USER=teyit
DB_NAME=teyit
PHP_VER=8.3

DOMAIN="$(hostname -f 2>/dev/null || hostname)"
ADMIN_EMAIL=""
ADMIN_NAME="Yönetici"
DEMO=0
TLS=1
FIREWALL=1

while [[ $# -gt 0 ]]; do
  case "$1" in
    --domain)      DOMAIN="$2"; shift 2 ;;
    --admin-email) ADMIN_EMAIL="$2"; shift 2 ;;
    --admin-name)  ADMIN_NAME="$2"; shift 2 ;;
    --demo)        DEMO=1; shift ;;
    --no-tls)      TLS=0; shift ;;
    --no-firewall) FIREWALL=0; shift ;;
    -h|--help)     sed -n '2,20p' "$0"; exit 0 ;;
    *) echo "Bilinmeyen seçenek: $1" >&2; exit 2 ;;
  esac
done
SCHEME=https; [[ $TLS -eq 0 ]] && SCHEME=http

SRC_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
say()  { printf '\n\033[1;34m==>\033[0m %s\n' "$*"; }
warn() { printf '\033[1;33m[!]\033[0m %s\n' "$*" >&2; }
die()  { printf '\033[1;31m[x]\033[0m %s\n' "$*" >&2; exit 1; }

[[ $EUID -eq 0 ]] || die "root olarak çalıştırın: sudo $0"
. /etc/os-release
[[ "${ID}" == "ubuntu" && "${VERSION_ID}" == "24.04" ]] || warn "Ubuntu 24.04 bekleniyordu, bulunan: ${PRETTY_NAME}. Devam ediliyor."
[[ -f "$SRC_DIR/public/index.php" ]] || die "Teyit kaynak kodu bulunamadı: $SRC_DIR"
HAS_SYSTEMD=0; [[ -d /run/systemd/system ]] && HAS_SYSTEMD=1

# --------------------------------------------------------------------- Paketler
say "Paketler kuruluyor"
export DEBIAN_FRONTEND=noninteractive
apt-get update -qq
apt-get install -y -qq --no-install-recommends \
  nginx mariadb-server openssl rsync ca-certificates \
  php${PHP_VER}-fpm php${PHP_VER}-cli php${PHP_VER}-mysql php${PHP_VER}-mbstring \
  php${PHP_VER}-intl php${PHP_VER}-xml php${PHP_VER}-ldap >/dev/null

svc() { # svc start|restart|reload|enable NAME
  if [[ $HAS_SYSTEMD -eq 1 ]]; then systemctl "$1" "$2"; else service "$2" "${1/enable/start}" >/dev/null || true; fi
}
svc enable mariadb; svc start mariadb

# --------------------------------------------------------------------- Kullanıcı ve dizinler
say "Sistem kullanıcısı ve dizinler"
id -u "$APP_USER" >/dev/null 2>&1 || useradd --system --home-dir "$APP_DIR" --shell /usr/sbin/nologin "$APP_USER"
install -d -o root -g root -m 0755 "$APP_DIR"
install -d -o root -g "$APP_USER" -m 0750 "$CONF_DIR"
install -d -o "$APP_USER" -g "$APP_USER" -m 0750 "$DATA_DIR" "$DATA_DIR/sessions" "$DATA_DIR/pending" "$DATA_DIR/imports"
install -d -o root -g root -m 0700 "$BACKUP_DIR"

# Kod root'a ait ve uygulama kullanıcısı tarafından YAZILAMAZ.
rsync -a --delete --exclude '.git' --exclude 'config/config.php' --exclude 'tests' "$SRC_DIR/" "$APP_DIR/"
chown -R root:root "$APP_DIR"
find "$APP_DIR" -type d -exec chmod 0755 {} +
find "$APP_DIR" -type f -exec chmod 0644 {} +
chmod 0755 "$APP_DIR"/deploy/*.sh

# --------------------------------------------------------------------- Veritabanı
say "Veritabanı"
gen_pass() { openssl rand -base64 36 | tr -dc 'A-Za-z0-9' | head -c 32; }
if [[ ! -f "$CONF_DIR/config.php" ]]; then
  APP_PASS="$(gen_pass)"; MIG_PASS="$(gen_pass)"
  sed -e "s/__DB_NAME__/$DB_NAME/g" -e "s/__APP_PASS__/$APP_PASS/" -e "s/__MIGRATE_PASS__/$MIG_PASS/" \
      "$SRC_DIR/deploy/mariadb/users.sql" | mariadb
  cat > "$CONF_DIR/config.php" <<PHP
<?php
// install.sh tarafından üretildi: $(date -Iseconds)
return [
    'db' => ['dsn' => 'mysql:unix_socket=/run/mysqld/mysqld.sock;dbname=$DB_NAME;charset=utf8mb4', 'user' => 'teyit_app', 'pass' => '$APP_PASS'],
    'db_migrate' => ['dsn' => 'mysql:unix_socket=/run/mysqld/mysqld.sock;dbname=$DB_NAME;charset=utf8mb4', 'user' => 'teyit_migrate', 'pass' => '$MIG_PASS'],
    'secure_cookies' => $([[ $TLS -eq 1 ]] && echo true || echo false),
    'debug' => false,
    // E-postalardaki bağlantılar bu adresle kurulur.
    'base_url' => '$SCHEME://$DOMAIN',
    // Yüklenen listeler (kanıt) ve onay bekleyen yüklemeler.
    'data_dir' => '$DATA_DIR',
    // E-posta, Active Directory / LDAP ve GLPI: örnekler için
    // $APP_DIR/config/config.example.php dosyasına bakın.
    'mail' => ['transport' => 'off'],
    'ldap' => ['enabled' => false],
    'glpi' => ['enabled' => false],
];
PHP
  chown root:"$APP_USER" "$CONF_DIR/config.php"
  chmod 0640 "$CONF_DIR/config.php"
else
  echo "    $CONF_DIR/config.php mevcut; veritabanı hesaplarına dokunulmadı."
  grep -q "'data_dir'" "$CONF_DIR/config.php" || sed -i "s#^];#    'data_dir' => '$DATA_DIR',
];#" "$CONF_DIR/config.php"
fi

say "Migration'lar"
php "$APP_DIR/bin/migrate.php"

# --------------------------------------------------------------------- PHP-FPM
say "PHP-FPM havuzu"
install -m 0644 "$SRC_DIR/deploy/php-fpm/teyit.conf" "/etc/php/$PHP_VER/fpm/pool.d/teyit.conf"
svc enable php${PHP_VER}-fpm; svc restart php${PHP_VER}-fpm

# --------------------------------------------------------------------- Nginx + TLS
say "Nginx"
if [[ $TLS -eq 1 && ! -f /etc/ssl/teyit/teyit.crt ]]; then
  install -d -m 0755 /etc/ssl/teyit
  openssl req -x509 -newkey rsa:3072 -sha256 -days 825 -nodes \
    -keyout /etc/ssl/teyit/teyit.key -out /etc/ssl/teyit/teyit.crt \
    -subj "/CN=$DOMAIN" -addext "subjectAltName=DNS:$DOMAIN,DNS:localhost,IP:127.0.0.1" 2>/dev/null
  chmod 0600 /etc/ssl/teyit/teyit.key
  echo "    Kendinden imzalı sertifika üretildi. Alan adınız varsa: certbot --nginx -d $DOMAIN"
fi
NGINX_TEMPLATE="$SRC_DIR/deploy/nginx/teyit.conf"
[[ $TLS -eq 0 ]] && NGINX_TEMPLATE="$SRC_DIR/deploy/nginx/teyit-http.conf"
install -m 0644 "$SRC_DIR/deploy/nginx/teyit-common.conf" /etc/nginx/snippets/teyit-common.conf
sed "s/__DOMAIN__/$DOMAIN/g" "$NGINX_TEMPLATE" > /etc/nginx/sites-available/teyit.conf
ln -sf /etc/nginx/sites-available/teyit.conf /etc/nginx/sites-enabled/teyit.conf
rm -f /etc/nginx/sites-enabled/default
nginx -t -q
svc enable nginx; svc restart nginx

# --------------------------------------------------------------------- systemd zamanlayıcıları
if [[ $HAS_SYSTEMD -eq 1 ]]; then
  say "systemd zamanlayıcıları"
  install -m 0644 "$SRC_DIR"/deploy/systemd/*.service "$SRC_DIR"/deploy/systemd/*.timer /etc/systemd/system/
  systemctl daemon-reload
  systemctl enable --now teyit-backup.timer teyit-daily.timer
else
  warn "systemd yok (konteyner?); zamanlayıcılar atlandı."
fi

# --------------------------------------------------------------------- Güvenlik duvarı
if [[ $FIREWALL -eq 1 ]] && command -v ufw >/dev/null; then
  say "Güvenlik duvarı (UFW)"
  ufw allow OpenSSH >/dev/null
  ufw allow 'Nginx Full' >/dev/null
  ufw --force enable >/dev/null || warn "UFW etkinleştirilemedi."
fi

# --------------------------------------------------------------------- İlk kullanıcı
# "İlk kurulum" = hiç kullanıcı yok. (Config dosyasına bakılmaz: yarıda
# kesilmiş bir kurulum tekrar çalıştırıldığında da yönetici açılabilsin.)
USER_COUNT="$(mariadb -N -B -e "SELECT COUNT(*) FROM \`$DB_NAME\`.users")"
if [[ "$USER_COUNT" == "0" ]]; then
  if [[ $DEMO -eq 1 ]]; then
    say "Demo verisi yükleniyor"
    runuser -u "$APP_USER" -- php "$APP_DIR/bin/seed-demo.php"
  elif [[ -n "$ADMIN_EMAIL" ]]; then
    say "İlk yönetici"
    runuser -u "$APP_USER" -- php "$APP_DIR/bin/create-user.php" "$ADMIN_EMAIL" "$ADMIN_NAME" admin
  else
    warn "Yönetici açılmadı. Şunu çalıştırın: sudo -u $APP_USER php $APP_DIR/bin/create-user.php e-posta \"Ad\" admin"
  fi
fi

IP="$(hostname -I 2>/dev/null | awk '{print $1}')"
say "Kurulum tamam"
echo "    Adres:  $SCHEME://$DOMAIN/   (ya da $SCHEME://${IP:-sunucu-ip}/)"
echo "    Ayarlar: $CONF_DIR/config.php · Yedekler: $BACKUP_DIR"
