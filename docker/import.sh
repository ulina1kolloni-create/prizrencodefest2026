#!/bin/sh
set -eu

case "${1:-}" in
    schema|database)
        if [ "$1" = schema ]; then
            source_file=/schema/schema.sql
        else
            source_file=/transfer/database.sql
        fi
        if [ ! -f "$source_file" ] || [ ! -r "$source_file" ]; then
            echo "Import file is missing or unreadable: $source_file" >&2
            exit 1
        fi
        export MYSQL_PWD="$MYSQL_PASSWORD"
        count=$(mysql --host=db --user="$MYSQL_USER" --database="$MYSQL_DATABASE" \
            --batch --skip-column-names \
            --execute='SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()')
        if [ "$count" != 0 ]; then
            echo "Refusing import: the target database is not empty." >&2
            exit 1
        fi
        echo "Importing into the empty replacement database."
        mysql --host=db --user="$MYSQL_USER" --database="$MYSQL_DATABASE" \
            --default-character-set=utf8mb4 < "$source_file"
        echo "Database import finished."
        ;;
    files)
        if [ ! -d /transfer/private ]; then
            echo "Missing private upload directory: /transfer/private" >&2
            exit 1
        fi
        if [ -n "$(ls -A /destination)" ]; then
            echo "Refusing import: the private uploads volume is not empty." >&2
            exit 1
        fi
        cp -a /transfer/private/. /destination/
        chown -R 33:33 /destination
        echo "Private uploads imported."
        ;;
    *)
        echo "Usage: import.sh schema|database|files" >&2
        exit 2
        ;;
esac
