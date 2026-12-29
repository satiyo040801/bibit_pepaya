FROM php:8.2-apache

# Install ekstensi PHP yang dibutuhkan aplikasi (PDO MySQL) & aktifkan modul Apache
RUN apt-get update && apt-get install -y --no-install-recommends \
    libzip-dev \
    && docker-php-ext-install pdo pdo_mysql \
    && a2enmod rewrite headers \
    && echo "ServerName localhost" >> /etc/apache2/apache2.conf \
    && rm -rf /var/lib/apt/lists/*

# Konfigurasi PHP untuk lingkungan production
RUN { \
    echo "date.timezone = Asia/Makassar"; \
    echo "upload_max_filesize = 10M"; \
    echo "post_max_size = 12M"; \
    echo "expose_php = Off"; \
    echo "display_errors = Off"; \
    echo "log_errors = On"; \
} > /usr/local/etc/php/conf.d/balebibit.ini

WORKDIR /var/www/html

# Salin source code aplikasi ke document root Apache
COPY . /var/www/html/

# Pastikan direktori storage & upload tersedia serta dapat ditulis oleh Apache (www-data)
RUN mkdir -p /var/www/html/storage/bukti_pembayaran \
             /var/www/html/storage/cache \
             /var/www/html/assets/images/uploads \
             /var/www/html/assets/images/avatars \
    && chown -R www-data:www-data /var/www/html/storage /var/www/html/assets/images \
    && chmod -R 775 /var/www/html/storage /var/www/html/assets/images

EXPOSE 80
