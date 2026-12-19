# syntax=docker/dockerfile:1
# ---- Stage 1: install Composer dependencies (no dev) ----
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock* ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist --no-scripts --no-autoloader --ignore-platform-reqs
COPY src ./src
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative

# ---- Stage 2: PHP 8.3 + Apache runtime ----
FROM php:8.3-apache
LABEL org.opencontainers.image.title="covertype-backend-php" \
      org.opencontainers.image.description="PHP REST API for the Forest Cover Type research platform"
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public \
    DB_PATH=/var/www/html/var/app.sqlite
RUN a2enmod rewrite headers \
    && sed -ri 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
    && sed -ri 's!AllowOverride None!AllowOverride All!g' /etc/apache2/apache2.conf \
    && printf 'ServerName localhost\nServerTokens Prod\nServerSignature Off\n' > /etc/apache2/conf-available/hardening.conf \
    && a2enconf hardening \
    && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
WORKDIR /var/www/html
COPY --from=vendor /app/vendor ./vendor
COPY public ./public
COPY src ./src
COPY data ./data
RUN mkdir -p var && chown -R www-data:www-data var
EXPOSE 80
HEALTHCHECK --interval=15s --timeout=5s --start-period=10s --retries=5 \
  CMD php -r 'exit(@file_get_contents("http://127.0.0.1/api/stats") === false ? 1 : 0);'
