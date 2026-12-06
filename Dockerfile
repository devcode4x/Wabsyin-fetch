FROM php:8.3-apache

ENV APACHE_DOCUMENT_ROOT=/var/www/html/public

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        ca-certificates \
        curl \
        ffmpeg \
        git \
        python3 \
        unzip \
    && rm -rf /var/lib/apt/lists/*

RUN docker-php-ext-install opcache

RUN a2enmod rewrite headers

# Write a real vhost. FallbackResource sends every unknown path
# to index.php, so Slim routing works without .htaccess.
RUN printf '%s\n' \
    '<VirtualHost *:80>' \
    '    DocumentRoot /var/www/html/public' \
    '    <Directory /var/www/html/public>' \
    '        Options -Indexes +FollowSymLinks' \
    '        AllowOverride All' \
    '        Require all granted' \
    '        DirectoryIndex index.php' \
    '        FallbackResource /index.php' \
    '    </Directory>' \
    '    ErrorLog ${APACHE_LOG_DIR}/error.log' \
    '    CustomLog ${APACHE_LOG_DIR}/access.log combined' \
    '</VirtualHost>' \
    > /etc/apache2/sites-available/000-default.conf

RUN printf 'ServerName localhost\n' \
    > /etc/apache2/conf-available/servername.conf \
    && a2enconf servername

RUN curl -fsSL \
    https://github.com/yt-dlp/yt-dlp/releases/latest/download/yt-dlp \
    -o /usr/local/bin/yt-dlp \
    && chmod 0755 /usr/local/bin/yt-dlp

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Copy everything FIRST, then install, so the autoloader sees app/.
COPY . .

RUN composer install \
        --no-dev \
        --no-interaction \
        --no-progress \
        --prefer-dist \
    && composer dump-autoload --no-dev --optimize

# Hard fail the build if any PHP file still has a syntax error.
RUN find app public \
        -type f -name '*.php' -print0 \
    | xargs -0 -n1 php -l

# Prove the namespace resolves before the container ever starts.
RUN php -r "require 'vendor/autoload.php'; \
    class_exists('Wabsyin\\\\Core\\\\Config') \
    or exit('AUTOLOAD BROKEN: Wabsyin\\\\Core\\\\Config missing' . PHP_EOL);"

RUN mkdir -p storage/cache storage/logs storage/tmp \
    && chown -R www-data:www-data storage \
    && chmod -R 775 storage

EXPOSE 80

CMD ["apache2-foreground"]
