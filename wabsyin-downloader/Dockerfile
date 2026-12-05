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

RUN sed -ri \
    -e "s!/var/www/html!${APACHE_DOCUMENT_ROOT}!g" \
    /etc/apache2/sites-available/*.conf

RUN printf '%s\n' \
    '<Directory /var/www/html/public>' \
    '    Options FollowSymLinks' \
    '    AllowOverride All' \
    '    Require all granted' \
    '</Directory>' \
    > /etc/apache2/conf-available/wabsyin.conf \
    && a2enconf wabsyin

RUN printf '%s\n' \
    'ServerName 0.0.0.0' \
    >> /etc/apache2/apache2.conf

RUN curl -fsSL \
    https://github.com/yt-dlp/yt-dlp/releases/latest/download/yt-dlp \
    -o /usr/local/bin/yt-dlp \
    && chmod 0755 /usr/local/bin/yt-dlp

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY composer.json ./

RUN composer install \
    --no-dev \
    --no-interaction \
    --no-progress \
    --prefer-dist

COPY . .

RUN composer dump-autoload --no-dev --optimize \
    && find app public \
        -type f \
        -name '*.php' \
        -print0 \
        | xargs -0 -n1 php -l

RUN mkdir -p \
        storage/cache \
        storage/logs \
        storage/tmp \
    && chown -R www-data:www-data storage \
    && chmod -R 775 storage

EXPOSE 80

CMD ["apache2-foreground"]
