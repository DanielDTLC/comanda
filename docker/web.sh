#!/bin/sh
# Arranque del servidor web. No ejecuta migraciones: las hace el servicio "migrate" una sola vez,
# así varias réplicas no compiten y levantar una no depende de cuánto tarden.
set -e
rm -f /tmp/ready

# La clave de .env.example es pública: con ella cualquiera podría descifrar lo que guarda la aplicación
if [ "$APP_ENV" = production ] && [ "$APP_KEY" = "base64:Y2xhdmUtZGUtZWplbXBsby1uby11c2FyLWVuLXByb2Q=" ]; then
  echo "APP_KEY es la de ejemplo. Genera una propia antes de usar APP_ENV=production (ver .env.example)." >&2
  exit 1
fi

php artisan optimize

frankenphp run --config /etc/frankenphp/Caddyfile &
server=$!
trap 'kill -TERM $server' TERM INT

# Recién después de calentar se marca como listo y empieza a recibir clientes (ver healthcheck)
if php artisan app:warm --url="http://127.0.0.1:${PORT:-8000}"; then
  touch /tmp/ready
else
  echo "No se pudo calentar la aplicación" >&2
  kill -TERM $server
  exit 1
fi

wait $server
