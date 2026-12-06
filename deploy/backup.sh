#!/usr/bin/env bash
# Teyit gece yedeği: veritabanı dökümü ve yüklenen listeler. 14 gün saklanır.
# Geri yükleme: README > Yedekten geri dönüş.
set -euo pipefail

BACKUP_DIR=/var/backups/teyit
KEEP_DAYS=14
STAMP="$(date +%Y%m%d-%H%M%S)"
TARGET="$BACKUP_DIR/$STAMP"

umask 077
mkdir -p "$TARGET"

# --single-transaction: InnoDB için kilitsiz tutarlı döküm. --triggers: koruma kuralları da yedeklensin.
mariadb-dump --single-transaction --routines --triggers --default-character-set=utf8mb4 teyit \
  | gzip -9 > "$TARGET/teyit.sql.gz"

# Yüklenen kişi ve erişim listeleri (kanıt) zaten sıkıştırılmış; yalnızca paketlenir.
if [[ -d /var/lib/teyit/imports ]]; then
  tar -C /var/lib/teyit -cf "$TARGET/imports.tar" imports
fi

( cd "$TARGET" && sha256sum teyit.sql.gz $( [[ -f imports.tar ]] && echo imports.tar ) > SHA256SUMS )

find "$BACKUP_DIR" -mindepth 1 -maxdepth 1 -type d -mtime +"$KEEP_DAYS" -exec rm -rf {} +
echo "Yedek alındı: $TARGET ($(du -sh "$TARGET" | cut -f1))"
