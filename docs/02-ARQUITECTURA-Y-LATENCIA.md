# Arquitectura y latencia

## 1. Vista general

```mermaid
flowchart TD
    N["Navegador<br/>React"] -->|"HTTPS, mismo origen"| W["Web: Laravel 13<br/>API e interfaz"]
    P["Pasarela de pagos"] -->|"aviso firmado"| W
    W -->|"preparar y confirmar pago"| P
    W --> DB[("PostgreSQL<br/>SQLite en desarrollo")]
    W --> R[("Redis<br/>caché y cola")]
    R --> Q["Trabajador de cola<br/>avisos al cliente"]
    S["Tareas programadas<br/>expirar pedidos, facturas"] --> DB
    Q --> DB
    Q -->|"facturas firmadas"| SRI["SRI"]
    Q --> M["Correo y WhatsApp"]
    S -->|"reintentar facturas"| R
```

Es un **monolito modular**: un solo programa con responsabilidades separadas por dentro. La alternativa eran microservicios (pedidos, pagos e inventario por separado). Se descartó porque crear un pedido toca las tres cosas a la vez: separarlas cambiaría una transacción de base de datos por varias llamadas de red, con más latencia, más servicios que arrancar y riesgo de quedar a medias.

| Capa | Responsabilidad |
|---|---|
| `routes/api.php` | Qué rutas existen y qué rol entra en cada una |
| `SetTenant` y `BelongsToBranch` | Aislar los datos de cada sucursal |
| Controladores | Validar la entrada y dar forma a la respuesta |
| `OrderPricing` | Calcular precios, envío, cupón e IVA |
| `OrderService` | Crear pedidos, cambiar estados, reservar y devolver existencias |
| `PaymentService` | Cobros, avisos de la pasarela, reembolsos y cierre de caja |
| `CatalogService` | Menú en caché |
| `InvoiceService` y `app/Sri` | Numerar, generar, firmar y enviar facturas |
| `PayphoneGateway` | Preparar y verificar pagos con tarjeta |
| `OrderStatus` | Única definición de las transiciones y de quién las ejecuta |

## 2. Decisiones para no perder ni duplicar pedidos

**Existencias.** La condición va dentro de la actualización: `UPDATE … SET stock = stock - 2 WHERE … AND stock >= 2`. Si otra compra se adelantó, no se actualiza ninguna fila y el pedido se rechaza. Leer primero y restar después permitiría vender dos veces la última unidad.

**Doble envío.** La base exige que la pareja cliente y `Idempotency-Key` sea única. Si dos peticiones iguales llegan a la vez, la segunda falla al insertar, se deshace y responde con el pedido de la primera.

**Cambios simultáneos.** Cada transición bloquea el pedido y lo vuelve a leer antes de decidir. Así, si el pago entra justo cuando el pedido se está cancelando, queda marcado para reembolso.

**Avisos.** Se envían desde la cola y solo si la transacción se confirmó. Un reintento no repite el mensaje.

**Servicios externos.** Nada que dependa del SRI, del correo o de WhatsApp ocurre mientras el usuario espera. La única llamada externa dentro de una petición es la de PayPhone, porque el cliente necesita su respuesta, y tiene un tiempo máximo.

## 3. Latencia al levantar

Levantar un sistema Laravel tiene varias esperas distintas, y cada una necesita su propia solución.

| Causa | Por qué ocurre | Qué hace este proyecto |
|---|---|---|
| PHP compila cada archivo la primera vez | OPcache empieza vacío en cada arranque | `app:warm` hace peticiones reales a las rutas principales. Tiene que ser por HTTP: OPcache vive en el proceso web, no en la consola |
| Laravel lee configuración y rutas | Son decenas de archivos por petición | `php artisan optimize` en el arranque de producción. Por eso `env()` solo se usa en `config/` |
| La caché del menú está vacía | El primer cliente paga la consulta completa | Se llena al calentar. Al vencer, se responde con la copia anterior y se recalcula después de responder |
| Las migraciones retrasan el arranque | Se suelen ejecutar al iniciar la web | Un servicio aparte las corre una sola vez antes de levantar la web |
| Llega tráfico antes de estar listo | El proceso vive, pero todavía está frío | `/up` dice que vive. El contenedor se marca sano solo después de calentar y de que `/api/v1/health` compruebe base y caché |
| El alojamiento duerme el servicio | Los planes gratuitos apagan lo inactivo | Se resuelve eligiendo plan (sección 5). La interfaz avisa y reintenta mientras tanto |

### Latencia después de levantar

- **Un solo origen:** Laravel sirve también la interfaz, así que hay un solo servicio que despertar y no hay peticiones previas de CORS.
- **Sin escrituras ocultas:** se desactivó la actualización de `last_used_at` de Sanctum, que hacía un `UPDATE` en cada petición autenticada.
- **Conexión reutilizada:** abrir una conexión a PostgreSQL costaba más que casi cualquier consulta. Con `DB_PERSISTENT=true`, activado en Docker, se conserva entre peticiones.
- **Trabajo después de responder:** la auditoría se guarda cuando el cliente ya recibió la respuesta, y los avisos van a la cola.
- **Consultas bajo control:** fuera de producción, una consulta N+1 lanza un error. Las que pasan de 200 ms quedan en el registro.
- **Menos datos:** el menú usa ETag, y si no cambió responde 304 sin cuerpo. Las listas se paginan por cursor.
- **Interfaz por partes:** cada pantalla se descarga al abrirla.

## 4. Mediciones

Equipo de desarrollo con Windows 11, PHP 8.5, SQLite y el servidor integrado de PHP, en la misma máquina. Sirven para comparar antes y después, no para predecir los tiempos en producción.

| Escenario | Primera petición | Siguientes |
|---|---|---|
| Menú, servidor recién levantado | 107 a 108 ms | p50 31 ms, p95 34 ms |
| Menú, tras `app:warm` | 32 a 33 ms | igual |

En Docker, con FrankenPHP, PostgreSQL y Redis en la misma máquina, 60 peticiones al tablero de pedidos activos:

| Conexión a PostgreSQL | Respuesta p50 | Respuesta p95 | Base de datos p50 |
|---|---|---|---|
| Nueva en cada petición | 22,4 ms | 37,4 ms | 12,1 ms |
| Reutilizada | 12,9 ms | 16,1 ms | 2,7 ms |

Antes de escribir el sistema se midió un Laravel vacío: la primera petición tardó entre 336 y 444 ms, y las siguientes tuvieron una mediana de 8 a 14 ms en casi todas las corridas. En esa prueba, `optimize` y OPcache no cambiaron de forma clara la primera petición. Lo que la resuelve es **hacer esa primera petición antes de que llegue el cliente**.

Para repetirlas: `npm run test:carga`. Para ver el desglose de cualquier respuesta, revisa la cabecera `Server-Timing` en las herramientas del navegador (pestaña Red) o el medidor del menú lateral.

## 5. Alojamiento

El mayor retraso posible no está en el código, sino en el plan contratado.

| Opción | Comportamiento inactivo | Uso recomendado |
|---|---|---|
| Plan gratuito de Render | Se duerme a los 15 minutos; despertar tarda alrededor de un minuto | Solo para mostrar. Ábrelo unos minutos antes |
| Neon gratuito (PostgreSQL) | Se suspende a los 5 minutos; vuelve en unos cientos de milisegundos | Pruebas |
| Railway con modo serverless activado | Se duerme tras unos 10 minutos sin tráfico saliente | Dejar ese modo desactivado |
| Servidor propio o plan de pago siempre encendido | No se duerme | **Recomendado para producción** |

La web y la base deben estar en la misma región: un pedido hace varias consultas y cada una suma el viaje completo.

Fuentes: [Render, planes gratuitos](https://render.com/docs/free), [Neon, latencia de conexión](https://neon.com/docs/connect/connection-latency), [Railway, serverless](https://docs.railway.com/deployments/serverless), [Laravel 13, despliegue](https://laravel.com/docs/13.x/deployment).

## 6. Modelo de datos

```mermaid
erDiagram
    BRANCHES ||--o{ BRANCH_PRODUCTS : tiene
    PRODUCTS ||--o{ BRANCH_PRODUCTS : "existe en"
    CATEGORIES ||--o{ PRODUCTS : agrupa
    PRODUCTS ||--o{ PRODUCT_OPTIONS : extras
    USERS ||--o{ ADDRESSES : guarda
    USERS ||--o{ ORDERS : "pide o reparte"
    BRANCHES ||--o{ ORDERS : atiende
    COUPONS |o--o{ ORDERS : descuenta
    ORDERS ||--|{ ORDER_ITEMS : contiene
    ORDERS ||--|{ ORDER_STATUS_HISTORIES : registra
    ORDERS ||--o| PAYMENTS : cobra
    ORDERS ||--o{ CARD_ATTEMPTS : intenta
    ORDERS ||--o| INVOICES : factura
    CASH_CLOSES |o--o{ PAYMENTS : incluye
    ORDERS ||--o{ STOCK_MOVEMENTS : mueve
    ORDERS ||--o{ NOTIFICATION_LOGS : avisa
    USERS |o--o{ AUDIT_LOGS : ejecuta
```
