# Temas de la asignatura en el proyecto

Dónde se aplica cada tema. El caso práctico pide Laravel, así que los conceptos vistos con Python se aplican con su equivalente en PHP.

## Tema 1. Patrones MVC / MVT y entornos ágiles

| Papel | Django (MVT) | Laravel (MVC) | En este proyecto |
|---|---|---|---|
| Datos y relaciones | Model | Model | `backend/app/Models` |
| Recibe la petición y decide la respuesta | View | Controller | `backend/app/Http/Controllers` |
| Presentación | Template | View | Interfaz en React (`frontend/src`), y Blade para correos y PDF (`backend/resources/views`) |
| Rutas | `urls.py` | Rutas | `backend/routes/api.php` |

Las reglas de negocio van en `backend/app/Services`, para que los controladores solo validen y respondan.

**Entorno ágil:** `npm run setup` prepara el proyecto y `npm run dev` lo levanta. `npm run docker:demo` crea el entorno completo en contenedores. Cada cambio subido a `main` se publica solo en Railway.

## Tema 2. Modelado de datos, migraciones y ORM

- **Migraciones:** `backend/database/migrations` define toda la base y se versiona con el código. En Laravel se escriben a mano, a diferencia de `makemigrations` de Django, y se aplican solas en cada publicación, antes de recibir visitas.
- **ORM (Eloquent):** 18 modelos con relaciones uno a uno (pedido y factura), uno a muchos (pedido y sus productos) y muchos a muchos con datos propios (`BranchProduct`: existencias de cada producto en cada sucursal).
- **Integridad en la base:** claves foráneas, restricciones únicas contra pedidos, cobros y facturas duplicados, y disparadores que impiden alterar la auditoría.
- **Consultas:** carga anticipada de relaciones (fuera de producción, una consulta N+1 lanza un error), transacciones y bloqueo de filas.

## Tema 3. Middlewares: autenticación, autorización y multitenant

Las peticiones a rutas privadas pasan por estas capas, en este orden:

| Capa | Middleware | Si no se cumple |
|---|---|---|
| Autenticación: quién es | `auth:sanctum` | 401 |
| Aislamiento: de qué sucursal es | `SetTenant` | 403 si la cuenta no tiene sucursal |
| Autorización: qué puede hacer su rol | `EnsureRole` (`role:ADMIN,CASHIER`) | 403 |

`AuditTrail` registra además cada cambio, y `ServerTiming` mide la respuesta.

**Cómo funciona el aislamiento.** Cada sucursal es un inquilino (tenant). Todas comparten la base de datos y cada fila lleva su `branch_id`.

1. `SetTenant` toma la sucursal de la cuenta autenticada, nunca de lo que envía el cliente.
2. El trait `BelongsToBranch` agrega ese filtro a las consultas de pedidos, cobros, facturas, cierres, existencias y movimientos.
3. Un registro de otra sucursal responde 404, y crear uno en otra responde 403.

Administración y auditoría trabajan con todas las sucursales. Cada cliente ve solo sus propios pedidos.

La demostración trae una sola sucursal. El aislamiento se comprueba con varias en `backend/tests/Feature/TenantIsolationTest.php`:

```bash
npm test -- --filter=TenantIsolation
```
