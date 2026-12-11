#!/bin/sh
set -eu

if [ "$#" -ne 2 ] || [ ! -t 0 ]; then
    echo "Usage (interactive): counsel-create-admin email name" >&2
    exit 2
fi

trap 'stty echo' EXIT HUP INT TERM
printf 'Temporary administrator password (12+ characters): '
stty -echo
IFS= read -r COUNSEL_ADMIN_PASSWORD
stty echo
printf '\nConfirm password: '
stty -echo
IFS= read -r COUNSEL_ADMIN_PASSWORD_CONFIRM
stty echo
printf '\n'
export COUNSEL_ADMIN_PASSWORD COUNSEL_ADMIN_PASSWORD_CONFIRM
php /var/www/counsel-php/schema/create-admin.php "$1" "$2"
