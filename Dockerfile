FROM php:8.2-apache

RUN apt-get update && apt-get install -y --no-install-recommends \
        libcurl4-openssl-dev \
        libpng-dev \
        libjpeg62-turbo-dev \
        libfreetype6-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" gd curl \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*

# Configure PHP production error logging
RUN { \
        echo 'display_errors = Off'; \
        echo 'log_errors = On'; \
        echo 'error_reporting = E_ALL & ~E_DEPRECATED & ~E_NOTICE'; \
        echo 'upload_max_filesize = 16M'; \
        echo 'post_max_size = 20M'; \
    } > /usr/local/etc/php/conf.d/production.ini

# Allow .htaccess overrides and fix reverse-proxy directory redirects (strip internal :10000 port)
RUN sed -i 's/AllowOverride None/AllowOverride All/g' /etc/apache2/apache2.conf \
    && { \
        echo 'SetEnvIf X-Forwarded-Proto "^https$" IS_HTTPS_PROXY=1'; \
        echo 'Header always edit Location "^http://([^:/]+):[0-9]+(/.*)$" "https://$1$2" env=IS_HTTPS_PROXY'; \
        echo 'Header always edit Location "^http://([^:/]+):[0-9]+(/.*)$" "http://$1$2" env=!IS_HTTPS_PROXY'; \
    } > /etc/apache2/conf-available/proxy-redirects.conf \
    && a2enconf proxy-redirects

WORKDIR /var/www/html
COPY bpsms/bpsms/ /var/www/html/

RUN mkdir -p /var/www/html/uploads/brands /var/www/html/uploads/products \
    && chown -R www-data:www-data /var/www/html/uploads \
    && chmod -R 755 /var/www/html

EXPOSE 10000

CMD ["/bin/sh", "-c", "PORT=${PORT:-10000}; sed -i \"s/Listen 80/Listen ${PORT}/g\" /etc/apache2/ports.conf && sed -i \"s/:80/:${PORT}/g\" /etc/apache2/sites-available/000-default.conf && exec apache2-foreground"]
