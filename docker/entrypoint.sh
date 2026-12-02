#!/bin/sh
set -e

# Siapkan .env bila belum ada (fresh clone): salin contoh + buat APP_KEY
if [ ! -f .env ]; then
    cp .env.example .env
    php artisan key:generate --force
    echo ".env dibuat dari contoh + APP_KEY baru."
fi

# Pastikan direktori runtime ada dan bisa ditulis
mkdir -p storage/framework/{cache/data,sessions,testing,views} storage/logs storage/app/public bootstrap/cache

echo "Menunggu MySQL di ${DB_HOST:-mysql}:${DB_PORT:-3306}..."
until php -r '
$h = getenv("DB_HOST") ?: "mysql";
$p = getenv("DB_PORT") ?: "3306";
$d = getenv("DB_DATABASE") ?: "buku_penghubung";
$u = getenv("DB_USERNAME") ?: "buku";
$w = getenv("DB_PASSWORD") ?: "secret";
new PDO("mysql:host=$h;port=$p;dbname=$d", $u, $w);
' >/dev/null 2>&1; do
    echo "  MySQL belum siap, coba lagi 2 detik..."
    sleep 2
done
echo "MySQL siap."

# Jalankan migrasi (idempoten — aman dijalankan berkali-kali)
php artisan migrate --force

# Muat data contoh hanya sekali, hanya oleh service app (INIT_DB=true)
if [ "${INIT_DB:-true}" = "true" ]; then
    COUNT=$(php artisan tinker --execute='echo \App\Models\User::count();' 2>/dev/null || echo 0)
    if [ "$COUNT" = "0" ]; then
        php artisan db:seed --force
        echo "Data contoh dimuat (akun demo guru123/ortu123/pimpinan123/admin123)."
    fi
fi

# File yang dibuat oleh migrasi (root) harus bisa ditulis oleh Apache (www-data)
chown -R www-data:www-data storage bootstrap/cache

exec "$@"
