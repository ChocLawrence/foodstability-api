#!/bin/bash
# Nightly backup (deploy crontab, 02:40): PostgreSQL dump kept 14 days,
# uploaded files (storage/app/public) archived on Sundays, kept 4 weeks.
# Restore DB: pg_restore --clean --if-exists --no-owner -h 127.0.0.1 -U foodstability_user -d foodstability <file>
set -euo pipefail

APP_DIR=/var/www/foodstability-api
DEST=/home/deploy/backups/foodstability-api
TS=$(date +%Y%m%d-%H%M%S)

mkdir -p "$DEST"
umask 077

export PGPASSWORD=$(grep -E '^DB_PASSWORD=' "$APP_DIR/.env" | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//')
pg_dump -Fc --no-owner -h 127.0.0.1 -U foodstability_user foodstability > "$DEST/db-$TS.dump.partial"
mv "$DEST/db-$TS.dump.partial" "$DEST/db-$TS.dump"

if [ "$(date +%u)" = 7 ] || ! ls "$DEST"/uploads-*.tar.gz >/dev/null 2>&1; then
    tar -czf "$DEST/uploads-$TS.tar.gz.partial" -C "$APP_DIR/storage/app" public
    mv "$DEST/uploads-$TS.tar.gz.partial" "$DEST/uploads-$TS.tar.gz"
fi

find "$DEST" -name 'db-*.dump' -mtime +14 -delete
find "$DEST" -name 'uploads-*.tar.gz' -mtime +28 -delete
find "$DEST" -name '*.partial' -mtime +1 -delete
