#!/bin/sh
# Sao lưu MariaDB khi khởi động, sau đó lặp lại theo chu kỳ.
# Biến môi trường: DB_HOST, DB_NAME, DB_USER, DB_PASS,
# BACKUP_INTERVAL_SECONDS (mặc định 86400), BACKUP_RETENTION_DAYS (mặc định 14).
set -u

BACKUP_DIR="/backups"
INTERVAL="${BACKUP_INTERVAL_SECONDS:-86400}"
RETENTION="${BACKUP_RETENTION_DAYS:-14}"

mkdir -p "$BACKUP_DIR"

run_backup() {
    stamp="$(date +%Y%m%d-%H%M%S)"
    target="$BACKUP_DIR/${DB_NAME}-${stamp}.sql"

    if mariadb-dump --host="$DB_HOST" --user="$DB_USER" --password="$DB_PASS" \
        --single-transaction --routines --triggers --events \
        "$DB_NAME" > "$target.tmp"; then
        mv "$target.tmp" "$target"
        echo "[backup] Đã tạo $target"
    else
        rm -f "$target.tmp"
        echo "[backup] Sao lưu thất bại" >&2
    fi

    # Dọn các bản cũ hơn thời hạn lưu.
    find "$BACKUP_DIR" -name "${DB_NAME}-*.sql" -type f -mtime "+$RETENTION" -delete
}

while true; do
    run_backup
    sleep "$INTERVAL"
done
