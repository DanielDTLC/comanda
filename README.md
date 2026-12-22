# Comanda: sistema de pedidos a domicilio

Backend en **Laravel 13** que procesa pedidos de principio a fin (menú, compra, pago, cocina, reparto, caja y factura electrónica), con una interfaz web en React servida por el mismo Laravel. Está diseñado para que el primer cliente no pague la espera del arranque.

## Empezar

Requisitos: PHP 8.4 o superior, Composer 2 y Node 22 o superior. No hace falta instalar base de datos: en desarrollo usa SQLite.

```bash
npm run setup    # solo la primera vez: dependencias, base, datos de prueba e interfaz
npm run dev      # levanta servidor, cola y tareas programadas, y calienta la aplicación
```

- Sistema: http://127.0.0.1:8000
- Documentación de la API (OpenAPI): http://127.0.0.1:8000/docs/api

En Windows los scripts usan la configuración de `backend/php-local` y no modifican tu `php.ini`.

### Cuentas de prueba

La clave de todas es `Demo1234`. La pantalla de entrada tiene una comanda para cada una: al pulsarla se entra con ese rol. En el navegador la sesión es por pestaña, así que puedes abrir una pestaña por rol y ver el pedido avanzar.

| Rol | Correo | Qué hace |
|---|---|---|
| Cliente | `cliente@demo.test` | Pide, paga y sigue su pedido |
| Caja | `caja@demo.test` | Confirma, registra transferencias, asigna repartidor, cierra caja |
| Cocina | `cocina@demo.test` | Prepara y ajusta inventario |
| Reparto | `repartidor1@demo.test` | Toma entregas, cobra y entrega |
| Administración | `admin@demo.test` | Todo lo anterior, más productos, equipo y reportes |
| Auditoría | `auditor@demo.test` | Consulta ventas, cierres, inventario y auditoría |

### Demostración en cinco minutos

1. **Cliente:** agrega platos, elige "Tarjeta en línea" y pide. Abre el pedido y pulsa "Simular pago aprobado".
2. **Caja:** el pedido aparece solo en el tablero. Confírmalo.
3. **Cocina:** empieza a preparar y márcalo listo.
4. **Reparto:** toma la entrega, sal y márcala entregada.
5. **Cliente:** abre el pedido y pulsa "Ver factura".
6. **Administración:** revisa Facturas, Ventas y Auditoría.

El medidor al pie del menú lateral muestra el tiempo de la última respuesta, separado en servidor y base de datos.

## Instalar como aplicación (PWA)

La interfaz se adapta a celular, tableta y computador, y se puede instalar desde el navegador. Hace falta HTTPS o `localhost`.

- **Android y computador (Chrome o Edge):** botón "Instalar la app", en la entrada o en "Cuenta" / "Más".
- **iPhone y iPad (Safari):** Compartir y luego "Agregar a inicio".

Sin internet la aplicación abre y muestra el último menú que se cargó. Los pedidos, cobros y cuentas no se guardan en el dispositivo, y para enviar cambios hace falta conexión. Instalada, conserva la sesión hasta que venza o se pulse "Salir".

Son tres piezas: `backend/public/manifest.json`, `backend/public/sw.js` y `frontend/src/pwa.tsx`.

## Comandos

| Comando | Para qué |
|---|---|
| `npm test` | Pruebas automáticas del backend |
| `npm run test:postgres` | Las mismas pruebas y las compras simultáneas sobre PostgreSQL y Redis. Necesita Docker |
| `npm run test:carga` | Compras simultáneas con 4 procesos reales y medición de latencia |
| `npm run demo:reset` | Borra todo y vuelve a cargar los datos de prueba. Detén antes `npm run dev` |
| `npm run docker:demo` | Levanta todo en contenedores, con datos de prueba y buzón de correos |
| `npm run docker:demo:off` | Lo apaga y borra sus datos |
| `npm run build` | Recompila la interfaz después de cambiarla |
| `npm run artisan -- app:bench http://127.0.0.1:8000/api/v1/branches/1/menu` | Compara la primera petición con las siguientes |

## Estructura

```
backend/                 API en Laravel
  app/Enums/             Estados, roles y formas de pago (máquina de estados en OrderStatus)
  app/Services/          Reglas de negocio: precios, pedidos, pagos, catálogo
  app/Http/              Controladores, validación, permisos, auditoría y tiempos
  app/Sri/               Factura electrónica: clave de acceso, XML, firma y envío
  app/Jobs/              Avisos y facturas que se envían en segundo plano
  app/Console/Commands/  Expirar pedidos, calentar y medir
  routes/api.php         Todas las rutas con su rol
  tests/                 Pruebas
frontend/                Interfaz en React; se compila dentro de backend/public/app
docker/                  Imagen y arranque para producción
scripts/                 Preparar, levantar y probar
docs/                    Requerimientos, arquitectura y plan
```

## Documentos

1. [Requerimientos (SRS)](docs/01-REQUERIMIENTOS.md)
2. [Arquitectura y latencia](docs/02-ARQUITECTURA-Y-LATENCIA.md)
3. [Plan de fases y pendientes](docs/03-PLAN-DE-FASES.md)
4. [Integraciones: correo, WhatsApp, PayPhone y SRI](docs/04-INTEGRACIONES.md)
5. [Temas de la asignatura: MVC, ORM y middlewares multitenant](docs/05-TEMAS-DE-LA-ASIGNATURA.md)

## Docker

### Despliegue en una máquina limpia

Solo hacen falta Git y Docker (con Docker Compose v2). No se edita ningún archivo.

```bash
git clone https://github.com/DanielDTLC/comanda.git
cd comanda
cp .env.example .env          # Windows: copy .env.example .env
docker compose up -d --build
docker compose ps
```

La primera construcción descarga las imágenes base y tarda varios minutos. El sistema está listo cuando `db`, `redis` y `web` aparecen como `healthy`:

- Sistema: http://localhost:8000 (cuentas de prueba más arriba)
- Documentación de la API: http://localhost:8000/docs/api

Si el puerto 8000 está ocupado, cambia `WEB_PORT` en `.env`.

### Arquitectura de red y puertos

```mermaid
flowchart LR
    cliente([Navegador o Postman]) -->|"localhost:8000"| web
    subgraph docker [Docker Compose]
        subgraph publica [Red publica · bridge]
            web["web · API Laravel<br/>FrankenPHP :8000"]
            worker["worker · cola"]
            scheduler["scheduler · tareas"]
        end
        subgraph datos [Red datos · bridge interna, sin acceso desde fuera]
            db[("db · PostgreSQL :5432")]
            redis[("redis · Redis :6379")]
        end
        web --> db & redis
        worker --> db & redis
        scheduler --> db & redis
    end
    db --- pgdata[/volumen pgdata/]
    redis --- redisdata[/volumen redisdata/]
```

| Servicio | Puerto interno | Abierto al host | Usuario | Se reinicia solo |
|---|---|---|---|---|
| `web` | 8000 | Sí, `WEB_PORT` | `appuser` | Sí |
| `worker` | Ninguno | No | `appuser` | Sí |
| `scheduler` | Ninguno | No | `appuser` | Sí |
| `db` | 5432 | No | `postgres` | Sí |
| `redis` | 6379 | No | `redis` | Sí |
| `migrate` | Ninguno | No | `appuser` | No: prepara la base y termina |

Orden de arranque: `db` y `redis` llegan a `healthy`, `migrate` crea las tablas y después inician `web`, `worker` y `scheduler`.

### Medidas de endurecimiento

- **Secretos:** todos salen de `.env`, inyectado con `env_file`. Git solo guarda `.env.example`, con valores de ejemplo. En producción la aplicación no arranca con la `APP_KEY` de ejemplo.
- **Imagen en etapas:** Node, Composer y los compiladores se quedan en las etapas de construcción.
- **Sin root:** `appuser` (10001) escribe solo en `storage` y `bootstrap/cache`. El resto del contenedor es de solo lectura y no tiene capacidades de Linux.
- **Persistencia:** volúmenes con nombre para PostgreSQL, Redis y los archivos de la aplicación. No se monta código fuente.
- **Redis con clave**, además de estar en la red interna.

### Comprobar el despliegue

Con Node 22 o superior, este comando ejecuta todas las pruebas y muestra cada comando con su resultado:

```bash
node scripts/verificar.mjs            # todas
node scripts/verificar.mjs puertos    # una: despliegue, usuarios, puertos, e2e, recursos, reinicio, persistencia
```

Rutas del flujo de pedidos: `POST /api/v1/pedidos` y `PUT /api/v1/pedidos/{id}/estado`. Son las mismas acciones que `POST /api/v1/orders` y `POST /api/v1/orders/{id}/status`.

Para simular una caída hay que matar el proceso desde dentro, por ejemplo `docker compose exec worker sh -c 'kill 1'`. Con `docker stop` o `docker kill`, Docker entiende que lo detuviste tú y no lo reinicia.

### Demostración con buzón de correos

`npm run docker:demo` levanta lo mismo en http://localhost:8080, con los correos que recibiría el cliente en http://localhost:8025.

### Producción

1. En `.env`, usa `APP_ENV=production` y cambia `APP_KEY`, `DB_PASSWORD` y `REDIS_PASSWORD`. Hazlo antes del primer arranque: PostgreSQL guarda su clave al crear el volumen.
2. Ejecuta `docker compose up -d --build --wait`.
3. Crea la primera cuenta: `docker compose exec web php artisan app:create-admin tu@correo.com`. Muestra la clave una sola vez.
4. Crea sucursales y categorías desde la API; los productos y el equipo tienen pantalla.
5. Activa las [integraciones](docs/04-INTEGRACIONES.md). Para facturar con el SRI se agrega `compose.sri.yaml`.

Delante debe haber un servidor con HTTPS, y su dirección va en `TRUSTED_PROXIES`.

### Railway

Web, cola y tareas programadas van en un solo contenedor, y la base es un servicio PostgreSQL aparte.

1. Crea un proyecto con este repositorio y agrega una base PostgreSQL.
2. En el servicio web, abre Settings y configura:

| Ajuste | Valor |
|---|---|
| Builder | Dockerfile, en `docker/Dockerfile` |
| Pre-deploy command | `sh -c 'php artisan migrate --force && php artisan demo:seed'` |
| Start command | `railway.sh` |
| Healthcheck path | `/ready` (responde 200 solo cuando el sistema ya está caliente) |

3. Genera un dominio hacia el puerto 8080 y define estas variables:

```
APP_NAME=Comanda
APP_ENV=local
APP_DEBUG=false
APP_KEY=          (npm run artisan -- key:generate --show)
APP_URL=https://${{RAILWAY_PUBLIC_DOMAIN}}
LOG_CHANNEL=stderr
DB_CONNECTION=pgsql
DB_URL=${{Postgres.DATABASE_URL}}
DB_PERSISTENT=true
CACHE_STORE=file
QUEUE_CONNECTION=database
SESSION_DRIVER=array
TRUSTED_PROXIES=*
PORT=8080
```

`CACHE_STORE=file` sirve mientras haya un solo contenedor. Con varias réplicas hay que agregar Redis.

`APP_ENV=local` es solo para una demostración: carga datos de prueba y deja entrar a cualquiera con los botones de cada rol. Para un negocio real usa `APP_ENV=production` desde el inicio, con una base vacía, y crea la primera cuenta con `php artisan app:create-admin`.
