FROM docker.io/library/composer:2 AS vendor
WORKDIR /app
COPY . .
RUN composer install --no-dev --no-interaction --no-progress

FROM docker.io/library/php:8.4-apache
RUN docker-php-ext-install opcache

COPY docker/apache.conf /etc/apache2/conf-enabled/app.conf
RUN a2enmod rewrite \
    && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && echo 'expose_php = Off' > "$PHP_INI_DIR/conf.d/app.ini" \
    && echo 'Listen ${PORT}' > /etc/apache2/ports.conf \
    && sed -i 's/:80>/:${PORT}>/; s#/var/www/html#/var/www/html/public#' /etc/apache2/sites-available/000-default.conf

# Only safe defaults here. The host sets APP_KEY, OPENWEATHER_API_KEY and FRONTEND_URL.
ENV PORT=10000 APP_NAME=WeatherWise APP_ENV=production APP_DEBUG=false LOG_CHANNEL=stderr

COPY --from=vendor /app /var/www/html
RUN chown -R www-data:www-data storage bootstrap/cache
USER www-data

# Cache the config at start, because the host's settings do not exist at build time.
CMD ["sh", "-c", "php artisan optimize && exec apache2-foreground"]
