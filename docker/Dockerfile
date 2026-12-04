# 1. Interfaz
FROM node:24-alpine AS frontend
WORKDIR /src/frontend
COPY frontend/package*.json ./
RUN npm ci
COPY frontend ./
RUN npm run build

# 2. Aplicación: FrankenPHP (servidor web y PHP en un solo proceso)
FROM dunglas/frankenphp:1-php8.5-alpine
RUN install-php-extensions pdo_pgsql redis intl pcntl zip bcmath
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY docker/php.ini $PHP_INI_DIR/conf.d/99-delivery.ini

WORKDIR /app
COPY backend/composer.json backend/composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction
COPY backend ./
COPY --from=frontend /src/backend/public/app ./public/app
RUN composer dump-autoload --optimize --no-dev && chmod -R ug+rwX storage bootstrap/cache

COPY docker/Caddyfile /etc/frankenphp/Caddyfile
COPY docker/web.sh docker/railway.sh /usr/local/bin/
RUN chmod +x /usr/local/bin/web.sh /usr/local/bin/railway.sh

EXPOSE 8000
CMD ["web.sh"]
