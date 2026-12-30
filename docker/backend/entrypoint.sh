#!/bin/sh
set -e

# Wait for PostgreSQL before running migrations.
if [ "$DB_CONNECTION" = "pgsql" ]; then
  echo "Waiting for PostgreSQL at ${DB_HOST:-postgres}:${DB_PORT:-5432}..."
  until php -r '
    $h = getenv("DB_HOST") ?: "postgres";
    $p = getenv("DB_PORT") ?: "5432";
    $d = getenv("DB_DATABASE") ?: "mapx";
    $u = getenv("DB_USERNAME") ?: "mapx";
    $pw = getenv("DB_PASSWORD") ?: "";
    try { new PDO("pgsql:host=$h;port=$p;dbname=$d", $u, $pw); exit(0); }
    catch (Throwable $e) { exit(1); }
  '; do
    sleep 2
  done
fi

if [ ! -f .env ]; then
  cp .env.example .env
fi

if [ -z "$APP_KEY" ] && ! grep -q '^APP_KEY=base64:' .env; then
  php artisan key:generate --force
fi

php artisan migrate --force
php artisan mapx:ensure-wallets
php artisan config:cache
php artisan route:cache
php artisan view:cache

exec "$@"
