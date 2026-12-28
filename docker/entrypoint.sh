#!/bin/sh
set -e

cd /var/www/html

# Ensure required Laravel runtime directories exist and are writable by www-data
mkdir -p \
    storage/app/private \
    storage/app/public \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/testing \
    storage/framework/views \
    storage/logs \
    bootstrap/cache \
    /run/nginx

chown -R www-data:www-data storage bootstrap/cache /run/nginx

# Run one-off commands (e.g. php artisan tinker, sh, phpunit) without starting web services
if [ "$1" != "/usr/bin/supervisord" ]; then
    exec "$@"
fi

# Render Nginx port dynamically (supports cloud platforms injecting $PORT)
PORT="${PORT:-80}"
sed "s/__PORT__/${PORT}/g" /etc/nginx/templates/default.conf.template > /etc/nginx/http.d/default.conf

# Support standard DATABASE_URL (Render, Neon, Railway) alongside Laravel's DB_URL
if [ -z "${DB_URL:-}" ] && [ -n "${DATABASE_URL:-}" ]; then
    export DB_URL="${DATABASE_URL}"
fi

# Verify APP_KEY is available from environment or a mounted .env file
HAS_APP_KEY=0
if [ -n "${APP_KEY:-}" ]; then
    HAS_APP_KEY=1
elif [ -f .env ] && grep -Eq '^APP_KEY=.+' .env; then
    HAS_APP_KEY=1
fi

if [ "$HAS_APP_KEY" -eq 0 ]; then
    if [ "${APP_ENV:-production}" = "production" ]; then
        echo "ERROR: APP_KEY is not set. Generate one and set it in your environment:" >&2
        echo "  docker compose run --rm app php artisan key:generate --show" >&2
        exit 1
    else
        echo "WARN: APP_KEY is not set; generating an ephemeral key for ${APP_ENV:-local} mode."
        APP_KEY="$(php artisan key:generate --show --no-interaction)"
        export APP_KEY
    fi
fi

# Wait for database connectivity (supports DB_URL or DB_HOST/DB_PORT)
DB_CONN="${DB_CONNECTION:-pgsql}"
if [ "${WAIT_FOR_DB:-true}" = "true" ] && [ "$DB_CONN" != "sqlite" ]; then
    DB_WAIT_TIMEOUT="${DB_WAIT_TIMEOUT:-30}"
    echo "Waiting for database (${DB_CONN}) to accept connections (timeout: ${DB_WAIT_TIMEOUT}s)..."
    ELAPSED=0
    until php -r '
        $url = getenv("DB_URL") ?: "";
        $conn = getenv("DB_CONNECTION") ?: "pgsql";
        if ($url !== "") {
            $p = parse_url($url);
            $scheme = $p["scheme"] ?? $conn;
            $driver = ($scheme === "postgresql" || $scheme === "postgres") ? "pgsql" : $scheme;
            $host = $p["host"] ?? "127.0.0.1";
            $port = $p["port"] ?? ($driver === "pgsql" ? 5432 : 3306);
            $db = ltrim($p["path"] ?? "", "/");
            $user = isset($p["user"]) ? urldecode($p["user"]) : "";
            $pass = isset($p["pass"]) ? urldecode($p["pass"]) : "";
            parse_str($p["query"] ?? "", $query);
            $sslmode = $query["sslmode"] ?? (getenv("DB_SSLMODE") ?: "prefer");
        } else {
            $driver = ($conn === "mariadb") ? "mysql" : $conn;
            $host = getenv("DB_HOST") ?: "127.0.0.1";
            $port = getenv("DB_PORT") ?: ($driver === "pgsql" ? "5432" : "3306");
            $db = getenv("DB_DATABASE") ?: "";
            $user = getenv("DB_USERNAME") ?: "";
            $pass = getenv("DB_PASSWORD") ?: "";
            $sslmode = getenv("DB_SSLMODE") ?: "prefer";
        }
        $dsn = $driver === "pgsql"
            ? "pgsql:host={$host};port={$port};dbname={$db};sslmode={$sslmode}"
            : "{$driver}:host={$host};port={$port};dbname={$db}";
        try {
            new PDO($dsn, $user, $pass, [PDO::ATTR_TIMEOUT => 3, PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            exit(0);
        } catch (Throwable $e) {
            exit(1);
        }
    ' >/dev/null 2>&1; do
        ELAPSED=$((ELAPSED + 1))
        if [ "$ELAPSED" -ge "$DB_WAIT_TIMEOUT" ]; then
            echo "ERROR: Timed out waiting for database after ${DB_WAIT_TIMEOUT}s." >&2
            exit 1
        fi
        sleep 1
    done
    echo "Database is ready."
fi

# Create public storage symlink if missing
if [ ! -L public/storage ]; then
    php artisan storage:link --no-interaction || true
fi

# Run migrations automatically unless disabled (set RUN_MIGRATIONS=false for multi-replica clusters)
if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
    echo "Running database migrations..."
    php artisan migrate --force --no-interaction
fi

# Optionally seed initial data (disabled by default)
if [ "${RUN_SEED:-false}" = "true" ]; then
    echo "Running database seeders..."
    php artisan db:seed --force --no-interaction
fi

# Cache framework artifacts in production; clear stale bootstrap caches in local/development
if [ "${APP_ENV:-production}" = "production" ]; then
    echo "Optimizing Laravel caches for production..."
    php artisan optimize --no-interaction
else
    php artisan config:clear --no-interaction
    php artisan route:clear --no-interaction
    php artisan view:clear --no-interaction
    php artisan event:clear --no-interaction
fi

# Re-apply ownership after artisan commands so PHP-FPM (www-data) can write logs and caches
chown -R www-data:www-data storage bootstrap/cache

exec "$@"
