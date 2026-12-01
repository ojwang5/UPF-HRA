#!/bin/sh
set -e

# Directory the legacy importer reads from; the live database is MySQL/MariaDB.
# uploads/ stores personnel photos and generated thumbnails.
mkdir -p /var/www/html/data \
         /var/www/html/public/uploads/photos \
         /var/www/html/public/uploads/thumbs

# A freshly attached Docker volume may be owned by root — make sure the Apache
# user (www-data) can read/write uploads and any mounted legacy SQLite file.
if [ "$(id -u)" = "0" ]; then
    chown -R www-data:www-data /var/www/html/data /var/www/html/public/uploads 2>/dev/null || true
fi

# Defaults match docker-compose.yml; environment variables win.
DB_HOST="${DB_HOST:-db}"
DB_PORT="${DB_PORT:-3306}"
DB_NAME="${DB_NAME:-hras}"
DB_USER="${DB_USER:-hras}"
DB_PASS="${DB_PASS:-hras_pass}"
export DB_HOST DB_PORT DB_NAME DB_USER DB_PASS

echo "Waiting for MySQL/MariaDB at ${DB_HOST}:${DB_PORT} (database ${DB_NAME})..."
i=0
until php -r '
    $dsn = sprintf(
        "mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4",
        getenv("DB_HOST"), getenv("DB_PORT"), getenv("DB_NAME")
    );
    $pass = getenv("DB_PASS");
    if ($pass === false) { $pass = ""; }
    new PDO($dsn, getenv("DB_USER"), $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_TIMEOUT => 2,
    ]);
' >/dev/null 2>&1; do
    i=$((i + 1))
    if [ "$i" -ge 60 ]; then
        echo "ERROR: database did not become ready within 60 seconds" >&2
        exit 1
    fi
    sleep 1
done

# The application creates tables/seeds on first request; no separate SQL dump
# needs to be imported. Hand off to the base image entrypoint.
exec docker-php-entrypoint "$@"
