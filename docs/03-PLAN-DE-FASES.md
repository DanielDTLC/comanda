# Plan de fases

## Fase 1. Núcleo del pedido: terminada

- Cuentas, roles y sucursales.
- Menú con extras, disponibilidad e inventario por sucursal.
- Cotización, pedido, cupones y máquina de estados.
- Pagos en efectivo, por transferencia y por aviso firmado de pasarela.
- Reparto, cierre de caja, reportes y auditoría.
- Interfaz para los seis roles.
- Calentamiento, medición de tiempos y prueba con compras simultáneas.

## Fase 2. Entorno de producción: lista para publicar

Terminado y comprobado:

- Contenedores de web, cola, tareas programadas, PostgreSQL y Redis. La web recibe tráfico solo después de calentarse.
- Pruebas automáticas y compras simultáneas sobre PostgreSQL y Redis.
- Arranque en modo producción: sin datos de prueba, sin pagos simulados y con la documentación oculta.

Por hacer al contratar el alojamiento:

1. Publicar con HTTPS en un plan siempre encendido y medir RNF-02 y RNF-03 allí.
2. Configurar respaldos de la base y probar una restauración.
3. Ejecutar las pruebas en cada cambio (integración continua) y medir cobertura.

## Fase 3. Conexiones reales: programadas, faltan las credenciales

| Conexión | Qué debe conseguir el negocio |
|---|---|
| Factura electrónica | RUC autorizado en el SRI y certificado de firma `.p12` |
| PayPhone | Cuenta PayPhone Business, token y código de tienda |
| WhatsApp | Cuenta de Meta, número y plantilla aprobada |
| Correo | Servidor SMTP |

Los pasos están en [Integraciones](04-INTEGRACIONES.md). **Termina cuando** un pedido real se paga, se avisa y se factura sin pasos manuales.

Queda por programar: recuperación de clave por correo y nota de crédito para devoluciones después de la entrega.

## Fase 4. Crecimiento

1. Doble factor para administración, caja y auditoría.
2. Pantallas para sucursales, categorías, cupones y extras. La API ya los administra.
3. Tablero en tiempo real con Laravel Reverb. Hoy se actualiza cada 5 segundos, suficiente para una operación pequeña.
4. Ubicación del repartidor en el mapa y distancia por calles. Hoy se usa línea recta.
5. Laravel Octane, si las mediciones muestran que el arranque del framework en cada petición es el límite.

## Riesgos

| Riesgo | Efecto | Qué hacer |
|---|---|---|
| Presentar en un plan gratuito dormido | Cerca de un minuto de espera | Abrirlo antes o presentar en local con `npm run dev` |
| El cliente paga y no regresa a la página | El pedido expira | PayPhone revierte el cobro a los 5 minutos |
| El SRI cambia su ficha técnica | Facturas rechazadas | Revisar sus versiones; el motivo se ve en Facturas |
| Distancia en línea recta | Envío cobrado de menos | Subir la tarifa por km o pasar a rutas reales (fase 4) |
| Reglas de IVA distintas a lo asumido | Totales incorrectos | Confirmar con contabilidad si el IVA aplica al envío y a todos los productos, y el límite de consumidor final |

## Decisiones por confirmar

- Un solo negocio con sucursales, en lugar de una plataforma con varios restaurantes.
- Promesa de 45 minutos, plazo de pago de 15 y máximo de 3 entregas por repartidor.
- El nombre "Comanda", que es provisional.
