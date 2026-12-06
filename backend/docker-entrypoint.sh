#!/bin/bash
set -euo pipefail

cd /var/www/html

# .env aanwezig? (verwacht from bind mount uit project root)
if [ ! -f .env ]; then
  echo "❌ .env ontbreekt in /var/www/html. Zorg dat root .env is gemount."
  exit 1
fi

# Forceer production flags via env (app leest dit boven .env als docker envs zijn gezet)
# APP_ENV / APP_DEBUG / APP_URL komen uit docker-compose 'environment'

# APP_KEY uit env of .env — NOOIT hier key:generate aanroepen.
# Een nieuwe APP_KEY breekt sessies; op Coolify moet APP_KEY een vaste secret zijn.
current_key="$(grep -E '^APP_KEY=' .env 2>/dev/null | cut -d= -f2- || true)"

if [ -n "${APP_KEY:-}" ]; then
  export APP_KEY
elif [ -n "$current_key" ]; then
  export APP_KEY="$current_key"
else
  echo "❌ APP_KEY ontbreekt. Zet een vaste APP_KEY in Coolify secrets / root .env."
  echo "   Nooit opnieuw genereren op een bestaande database — sessies/cookies breken dan."
  exit 1
fi

if [[ ! "$APP_KEY" =~ ^base64: ]] || [[ ${#APP_KEY} -lt 20 ]]; then
  echo "❌ APP_KEY ziet er ongeldig uit. Gebruik een vaste Laravel-key (base64:…)."
  exit 1
fi

# Rechten (veilig & stil)
chown -R www-data:www-data storage bootstrap/cache || true
chmod -R 775 storage bootstrap/cache || true

# Aantal workers voor de PHP built-in server (php artisan serve). Default 8 als niet via compose gezet,
# zodat requests parallel worden afgehandeld i.p.v. single-threaded (1 trage request blokkeert anders alles).
export PHP_CLI_SERVER_WORKERS="${PHP_CLI_SERVER_WORKERS:-8}"

# Autoload EERST op orde brengen, daarna package discovery.
# Lokaal (APP_ENV=local): inclusief require-dev (laravel/pail e.d.).
# Prod/staging: --no-dev, anders crashen artisan-commando's op PailServiceProvider
# als packages.php nog require-dev providers bevat.
rm -f bootstrap/cache/packages.php bootstrap/cache/services.php
if [ "${APP_ENV:-production}" = "local" ]; then
  composer dump-autoload -o --no-interaction --no-scripts 2>/dev/null || composer dump-autoload --no-interaction --no-scripts 2>/dev/null || true
else
  composer dump-autoload -o --no-dev --no-interaction --no-scripts 2>/dev/null || composer dump-autoload --no-dev --no-interaction --no-scripts 2>/dev/null || true
fi
php artisan package:discover --ansi || true

# Caches: eerst clear (verse staat), daarna Blade-views vooraf compileren.
php artisan config:clear || true
php artisan cache:clear || true
php artisan route:clear || true
php artisan view:clear || true

# Blade-views vooraf compileren zodat de EERSTE weergave van een (admin)pagina niet hoeft te
# compileren tijdens de request. Scheelt merkbaar bij het navigeren in de admin na een herstart.
php artisan view:cache || true

# (Optioneel) storage symlink
php artisan storage:link || true

# PostgreSQL CLI-tools voor database-backups (pg_dump / pg_restore)
if [ "${DB_CONNECTION:-}" = "pgsql" ] && ! command -v pg_dump >/dev/null 2>&1; then
  echo "postgresql-client ontbreekt in backend-image; installeren..."
  apt-get update -qq
  DEBIAN_FRONTEND=noninteractive apt-get install -y --no-install-recommends postgresql-client >/dev/null
fi

# Wacht op PostgreSQL (compose service `db` met healthcheck)
if [ -n "${DB_HOST:-}" ] && [ "${DB_HOST}" != "127.0.0.1" ] && [ "${DB_HOST}" != "localhost" ]; then
  echo "Wachten op database (${DB_HOST}:5432)..."
  for i in $(seq 1 60); do
    if php -r "
      \$h = getenv('DB_HOST') ?: 'db';
      \$p = (int) (getenv('DB_PORT') ?: 5432);
      \$errno = 0; \$err = '';
      \$s = @fsockopen(\$h, \$p, \$errno, \$err, 2);
      if (\$s) { fclose(\$s); exit(0); }
      exit(1);
    "; then
      echo "Database bereikbaar."
      break
    fi
    if [ "$i" -eq 60 ]; then
      echo "⚠️  Database niet bereikbaar na 60 pogingen; migraties worden overgeslagen."
    fi
    sleep 2
  done
fi

# Migraties + minimale seed (rollen, super admin, branches, thema's, …) als DB-variabelen aanwezig zijn
if [ -n "${DB_CONNECTION:-}" ] && [ -n "${DB_HOST:-}" ]; then
  php artisan migrate --force || true
  # Idempotent: veilig bij elke container-start. Maakt super-admin/rollen alleen aan als ze ontbreken;
  # een bestaand wachtwoord wordt NOOIT overschreven (DurableUserCredentials / firstOrCreate).
  php artisan nexa:ensure-bootstrap || true
fi

echo "Start Laravel scheduler (schedule:work) op de achtergrond..."
php artisan schedule:work >> storage/logs/scheduler.log 2>&1 &

echo "Start Laravel op 0.0.0.0:8000 (workers: ${PHP_CLI_SERVER_WORKERS})"
# --no-reload is verplicht voor PHP_CLI_SERVER_WORKERS: zonder vlag forceert Laravel 1 worker (hot-reload).
# Met meerdere workers kan n8n terugbellen naar /integrations/n8n/ai-chat/live-query terwijl de
# website-chat nog op het n8n-webhook-antwoord wacht (anders 30s timeout / deadlock).
exec php artisan serve --host=0.0.0.0 --port=8000 --no-reload
