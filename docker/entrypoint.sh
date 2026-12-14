#!/usr/bin/env bash
set -e

cd /var/www/html

if [ ! -f .env ] && [ -f .env.example ]; then
    cp .env.example .env
fi

if [ -f .env ]; then
    sed -i 's/^DB_HOST=.*/DB_HOST=mysql/' .env
    sed -i 's/^DB_DATABASE=.*/DB_DATABASE=clauseai_bot_db/' .env
    sed -i 's/^DB_USERNAME=.*/DB_USERNAME=clauseai_user/' .env
    sed -i 's/^DB_PASSWORD=.*/DB_PASSWORD=clauseai_pass/' .env
    sed -i 's|^APP_URL=.*|APP_URL=http://localhost:8002|' .env
fi

if [ ! -d vendor ] || [ ! -f vendor/autoload.php ]; then
    echo "[ClauseAI_Bot] Installing Composer dependencies..."
    composer install --no-interaction --prefer-dist --optimize-autoloader
fi

if ! grep -q "^APP_KEY=base64:" .env; then
    echo "[ClauseAI_Bot] Generating application key..."
    php artisan key:generate --force
fi

echo "[ClauseAI_Bot] Waiting for MySQL service..."
until php -r "new PDO('mysql:host=mysql;port=3306;dbname=clauseai_bot_db', 'clauseai_user', 'clauseai_pass');" >/dev/null 2>&1; do
    sleep 2
done
echo "[ClauseAI_Bot] MySQL is ready!"

php artisan migrate --seed --force

if [ ! -L public/storage ]; then
    php artisan storage:link || true
fi

php artisan config:cache || true
php artisan route:cache || true
php artisan view:cache || true

chown -R www-data:www-data storage bootstrap/cache
chmod -R 775 storage bootstrap/cache

exec "$@"
