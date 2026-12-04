#!/bin/sh
# Railway: web, cola y tareas programadas en un solo contenedor, para gastar menos.
# Las migraciones van antes, en el "Pre-deploy command" (ver README).
rm -f /tmp/ready

# La cola y las tareas esperan a que la web esté caliente, y se vuelven a levantar si terminan.
siempre() {
  until [ -f /tmp/ready ]; do sleep 1; done
  while :; do "$@"; sleep 2; done
}
siempre php artisan queue:work --queue=notifications,default --tries=3 --max-time=3600 &
siempre php artisan schedule:work &

exec web.sh
