FROM php:8.5-apache

LABEL app="buku-penghubung"

# Zona waktu sekolah: log OS + default PHP konsisten dengan WIB.
ENV TZ=Asia/Jakarta

# Alat bantu + ekstensi PHP yang dibutuhkan Laravel
RUN apt-get update \
    && apt-get install -y --no-install-recommends unzip git curl \
    && rm -rf /var/lib/apt/lists/*
RUN PHP_MAKEOPTS="-j2" docker-php-ext-install pdo_mysql

# Batas unggahan foto: 6 foto x 5 MB + overhead
RUN { echo 'upload_max_filesize=10M'; echo 'post_max_size=52M'; } > /usr/local/etc/php/conf.d/uploads.ini

# Composer
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

# Virtual host Apache: document root ke public/ + .htaccess Laravel diizinkan
COPY docker/000-default.conf /etc/apache2/sites-available/000-default.conf
RUN a2enmod rewrite \
    && echo "ServerName localhost" > /etc/apache2/conf-available/servername.conf \
    && a2enconf servername

WORKDIR /var/www

# Dependensi dulu supaya layer cache tidak rusak saat kode berubah
COPY composer.json composer.lock ./
RUN composer install --no-dev --prefer-dist --no-interaction --no-progress --no-scripts --no-autoloader

# Sisa aplikasi (termasuk .env — lihat .dockerignore)
COPY . .
RUN composer dump-autoload --optimize --no-dev \
    && php artisan package:discover --ansi \
    && chmod +x docker/entrypoint.sh

ENTRYPOINT ["./docker/entrypoint.sh"]
CMD ["apache2-foreground"]
