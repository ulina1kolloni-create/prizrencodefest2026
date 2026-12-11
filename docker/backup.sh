#!/bin/sh
set -eu
umask 077

case "${1:-}" in
    database)
        if [ -e /transfer/database.sql ] || [ -L /transfer/database.sql ]; then
            echo "Refusing backup: /transfer/database.sql already exists." >&2
            exit 1
        fi
        export MYSQL_PWD="$MYSQL_PASSWORD"
        count=$(mysql --host=db --user="$MYSQL_USER" --database="$MYSQL_DATABASE" \
            --batch --skip-column-names \
            --execute='SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()')
        if [ "$count" = 0 ]; then
            echo "Refusing backup: the source database is empty." >&2
            exit 1
        fi
        set -C
        mysqldump --host=db --user="$MYSQL_USER" --single-transaction \
            --no-tablespaces --set-gtid-purged=OFF --skip-add-drop-table \
            --default-character-set=utf8mb4 --hex-blob "$MYSQL_DATABASE" > /transfer/database.sql
        echo "Database backup created in the private transfer directory."
        ;;
    files)
        if [ -e /transfer/private ] || [ -L /transfer/private ]; then
            echo "Refusing backup: /transfer/private already exists." >&2
            exit 1
        fi
        mkdir /transfer/private
        cp -a /source/. /transfer/private/
        echo "Private files copied into the private transfer directory."
        ;;
    *)
        echo "Usage: backup.sh database|files" >&2
        exit 2
        ;;
esac
