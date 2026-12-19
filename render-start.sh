#!/usr/bin/env bash
set -e

PORT="${PORT:-10000}"
sed -ri "s/Listen [0-9]+/Listen ${PORT}/" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

# Ensure data directory exists (works with or without a Render Persistent Disk mounted at /var/data)
mkdir -p "${SIGNAGE_DATA_DIR:-/var/www/html/data}" /var/www/html/uploads
chown -R www-data:www-data "${SIGNAGE_DATA_DIR:-/var/www/html/data}" /var/www/html/uploads

exec apache2-foreground
