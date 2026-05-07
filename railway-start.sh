#!/usr/bin/env sh
set -eu

APACHE_PORT="8080"

# Ensure Apache has only one MPM loaded (required by mod_php images).
a2dismod mpm_event >/dev/null 2>&1 || true
a2dismod mpm_worker >/dev/null 2>&1 || true
a2enmod mpm_prefork >/dev/null 2>&1 || true

# Make updates idempotent and force Railway-safe Apache config on 8080.
sed -i -E "s/^Listen[[:space:]]+([0-9]+)$/Listen ${APACHE_PORT}/" /etc/apache2/ports.conf
sed -i -E "s/<VirtualHost[[:space:]]+\*:[0-9]+>/<VirtualHost *:${APACHE_PORT}>/" /etc/apache2/sites-available/000-default.conf

# Suppress AH00558 warning.
echo "ServerName localhost" > /etc/apache2/conf-available/servername.conf
a2enconf servername >/dev/null 2>&1 || true

exec apache2-foreground
