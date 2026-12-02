#!/bin/sh
set -e

# File yang dibuat runtime boleh ditulis root maupun www-data
# (terminal panel menjalankan artisan sebagai root, Apache sebagai www-data).
umask 0002

# Siapkan .env bila belum ada (fresh clone): salin contoh + buat APP_KEY
if [ ! -f .env ]; then
    cp .env.example .env
    php artisan key:generate --force
    echo ".env dibuat dari contoh + APP_KEY baru."
fi

# Pastikan direktori runtime ada dan bisa ditulis
mkdir -p storage/framework/{cache/data,sessions,testing,views} storage/logs storage/app/public/posts bootstrap/cache

# KRITIKAL: file log dibuat sejak awal dan dimiliki www-data. Tanpa ini,
# perintah artisan pertama yang dijalankan root (mis. lewat terminal panel)
# membuat laravel.log milik root:root → Apache tidak bisa menulis →
# semua request yang mencatat log meledak "Permission denied".
touch storage/logs/laravel.log
chown -R www-data:www-data storage bootstrap/cache
chmod -R u+rwX,g+rwX storage bootstrap/cache

# Symlink public/storage agar foto yang diunggah bisa dilayani lewat /storage/...
php artisan storage:link >/dev/null 2>&1 || true
[ -L public/storage ] || ln -s ../storage/app/public public/storage

# Cek koneksi MySQL — pesan error asli ditampilkan kalau gagal,
# supaya jelas penyebabnya (kredensial / nama database / host)
DB_WAIT='
$h = getenv("DB_HOST") ?: "mysql";
$p = getenv("DB_PORT") ?: "3306";
$d = getenv("DB_DATABASE") ?: "buku_penghubung";
$u = getenv("DB_USERNAME") ?: "buku";
$w = getenv("DB_PASSWORD") ?: "secret";
try {
    new PDO("mysql:host=$h;port=$p;dbname=$d", $u, $w);
    echo "OK";
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage());
    exit(1);
}
'

echo "Menunggu MySQL di ${DB_HOST:-mysql}:${DB_PORT:-3306}, database ${DB_DATABASE:-buku_penghubung}..."
ATTEMPT=0
until php -r "$DB_WAIT" >/dev/null 2>/tmp/db-wait.err; do
    ATTEMPT=$((ATTEMPT + 1))
    REASON=$(head -c 160 /tmp/db-wait.err 2>/dev/null)
    echo "  [${ATTEMPT}] MySQL belum siap: ${REASON:-tidak terjangkau}"
    if [ "$ATTEMPT" = "1" ]; then
        echo "      Artinya: Access denied = user/password salah · Unknown database = nama DB salah · Connection refused = host salah"
    fi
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

# File baru yang dibuat migrasi (sebagai root) dikembalikan ke www-data
chown -R www-data:www-data storage bootstrap/cache

# Scheduler di latar belakang: alarm keselamatan + pengingat jemput tiap menit.
# Ditanam di container app (bukan service terpisah) supaya di panel hosting
# mana pun cukup satu container — tidak ada lagi service yang bisa gagal start.
if [ "${RUN_SCHEDULER:-true}" = "true" ]; then
    touch storage/logs/scheduler.log
    chown www-data:www-data storage/logs/scheduler.log
    nohup php artisan schedule:work >> storage/logs/scheduler.log 2>&1 &
    echo "Scheduler berjalan di latar belakang (log: storage/logs/scheduler.log)."
fi

exec "$@"
