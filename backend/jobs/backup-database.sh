#!/bin/sh
set -eu
umask 077

backup_dir=/backups
interval=${BACKUP_INTERVAL_SECONDS:-86400}
retention=${BACKUP_RETENTION_DAYS:-14}
case $interval in ''|0|*[!0-9]*) echo "Invalid backup interval" >&2; exit 1 ;; esac
case $retention in ''|0|*[!0-9]*) echo "Invalid backup retention" >&2; exit 1 ;; esac

backup() {
    stamp=$(date -u +%Y%m%dT%H%M%SZ)
    temporary=$(mktemp "$backup_dir/.fitzone-XXXXXX")
    if MYSQL_PWD="$DB_PASS" mariadb-dump --host="$DB_HOST" --user="$DB_USER" \
        --single-transaction --quick --skip-lock-tables --no-tablespaces "$DB_NAME" > "$temporary"; then
        destination="$backup_dir/fitzone-$stamp.sql"
        mv "$temporary" "$destination"
        find "$backup_dir" -maxdepth 1 -type f -name 'fitzone-*.sql' -mtime "+$retention" -delete
        echo "Backup saved: $destination"
    else
        rm -f "$temporary"
        return 1
    fi
}

if [ "${1:-}" = "--once" ]; then
    backup
else
    while :; do
        if backup; then
            sleep "$interval"
        else
            echo "Backup failed; retrying in 60 seconds." >&2
            sleep 60
        fi
    done
fi
