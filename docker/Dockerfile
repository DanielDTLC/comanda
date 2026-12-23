# Imagen en tres etapas. Solo la última se publica: no lleva Composer, Node, compiladores ni pruebas.

# 1. Interfaz: compila React
FROM node:24-alpine AS frontend
WORKDIR /src/frontend
COPY frontend/package*.json ./
RUN npm ci
COPY frontend ./
RUN npm run build

# 2. Builder: extensiones de PHP y dependencias de Composer
FROM dunglas/frankenphp:1-php8.5-alpine AS builder
RUN install-php-extensions pdo_pgsql redis-6.3.0 intl pcntl zip bcmath
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY docker/php.ini $PHP_INI_DIR/conf.d/99-delivery.ini

WORKDIR /app
COPY backend/composer.json backend/composer.lock ./
RUN composer install --no-dev --optimize-autoloader --no-scripts --no-interaction
COPY backend ./
COPY --from=frontend /src/backend/public/app ./public/app
RUN composer dump-autoload --no-dev --optimize

# Reúne lo que se ejecuta. FrankenPHP trae un permiso especial para abrir puertos menores a 1024;
# aquí escucha en el 8000 y no lo necesita, así que se copia sin él.
RUN set -eux; \
    mkdir -p /runtime/usr/local/bin /runtime/usr/local/lib/php /runtime/usr/local/etc /runtime/etc; \
    cp /usr/local/bin/frankenphp /usr/local/bin/php /runtime/usr/local/bin/; \
    setcap -r /runtime/usr/local/bin/frankenphp 2>/dev/null || true; \
    cp -a /usr/local/lib/libphp.so /usr/local/lib/libwatcher-c.so* /runtime/usr/local/lib/; \
    cp -a /usr/local/lib/php/extensions /runtime/usr/local/lib/php/; \
    cp -a /usr/local/etc/php /runtime/usr/local/etc/; \
    cp "$PHP_INI_DIR/php.ini-production" /runtime/usr/local/etc/php/php.ini; \
    cut -d. -f1,2 /etc/alpine-release > /runtime/alpine-version; \
    scanelf --needed --nobanner --format '%n#p' --recursive /runtime/usr/local \
      | tr ',' '\n' | sort -u \
      | awk 'system("[ -e /usr/local/lib/" $1 " ]") == 0 { next } { print "so:" $1 }' > /runtime/paquetes

# 3. Runtime: Alpine con las bibliotecas justas y un usuario sin privilegios
FROM alpine:3.25 AS runtime
COPY --from=builder /runtime/paquetes /runtime/alpine-version /tmp/
# Las bibliotecas deben venir de la misma versión de Alpine con la que se compiló PHP
RUN set -eux; \
    test "$(cut -d. -f1,2 /etc/alpine-release)" = "$(cat /tmp/alpine-version)" \
      || { echo "Cambia 'FROM alpine' a la versión $(cat /tmp/alpine-version)" >&2; exit 1; }; \
    apk add --no-cache ca-certificates tzdata $(cat /tmp/paquetes); \
    rm /tmp/paquetes /tmp/alpine-version; \
    addgroup -S -g 10001 appgroup; \
    adduser -S -D -H -u 10001 -G appgroup -s /sbin/nologin appuser

COPY --from=builder /runtime/usr/local /usr/local
COPY docker/Caddyfile /etc/frankenphp/Caddyfile
COPY --chmod=0755 docker/web.sh docker/railway.sh /usr/local/bin/

# El código es de root y solo se puede leer. appuser escribe únicamente donde Laravel lo exige.
WORKDIR /app
COPY --from=builder /app ./
RUN chown -R appuser:appgroup storage bootstrap/cache && chmod -R u=rwX,g=rX,o= storage bootstrap/cache

# Caddy guarda aquí su estado temporal
ENV XDG_CONFIG_HOME=/tmp/caddy XDG_DATA_HOME=/tmp/caddy HOME=/tmp GODEBUG=cgocheck=0
USER appuser:appgroup
EXPOSE 8000
CMD ["web.sh"]
