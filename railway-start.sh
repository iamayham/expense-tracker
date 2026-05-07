#!/usr/bin/env sh
set -eu

APP_ROOT="/var/www/html"

exec php -S 0.0.0.0:8080 -t "${APP_ROOT}" "${APP_ROOT}/router.php"
