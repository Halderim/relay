#!/bin/sh
# Writes the bootstrap .env (ADR 0003) on first start and leaves it untouched afterwards.
set -eu

ENV_FILE=/config/.env
DB_PASSWORD_FILE=/config/db_password

if [ -f "$ENV_FILE" ]; then
    echo "Bootstrap .env already exists, keeping it."
    exit 0
fi

random_hex() {
    php -r "echo bin2hex(random_bytes($1));"
}

DB_PASSWORD=$(random_hex 24)

cat > "$ENV_FILE.tmp" <<EOF
APP_NAME=Chat
APP_ENV=production
APP_KEY=base64:$(php -r 'echo base64_encode(random_bytes(32));')
APP_DEBUG=false
APP_URL=${APP_URL:-http://localhost:8080}

LOG_CHANNEL=stderr

DB_CONNECTION=mariadb
DB_HOST=mariadb
DB_PORT=3306
DB_DATABASE=chat
DB_USERNAME=chat
DB_PASSWORD=$DB_PASSWORD

REDIS_CLIENT=phpredis
REDIS_HOST=redis
REDIS_PORT=6379

SESSION_DRIVER=redis
CACHE_STORE=redis
QUEUE_CONNECTION=redis
BROADCAST_CONNECTION=reverb

REVERB_APP_ID=$(php -r 'echo random_int(100000, 999999);')
REVERB_APP_KEY=$(random_hex 10)
REVERB_APP_SECRET=$(random_hex 20)
REVERB_HOST=reverb
REVERB_PORT=8080
REVERB_SCHEME=http
REVERB_SERVER_HOST=0.0.0.0
REVERB_SERVER_PORT=8080
EOF

# MariaDB re-reads the password file as its own unprivileged user, so it must be world-readable;
# the config volume is only mounted into this stack's containers.
printf '%s' "$DB_PASSWORD" > "$DB_PASSWORD_FILE"
chmod 644 "$DB_PASSWORD_FILE"

chown root:www-data "$ENV_FILE.tmp"
chmod 640 "$ENV_FILE.tmp"
mv "$ENV_FILE.tmp" "$ENV_FILE"

echo "Generated bootstrap .env."
