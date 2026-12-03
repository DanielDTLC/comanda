# Documento de especificación de requerimientos de software (SRS)

**Proyecto:** Comanda, sistema de procesamiento de pedidos a domicilio
**Caso práctico:** desarrollo integral del backend para procesar un flujo de trabajo específico, en Laravel, considerando la latencia al levantar
**Versión:** 1.1 (agrega factura electrónica, pasarela PayPhone y avisos por correo y WhatsApp)
**Fecha:** 3 de diciembre de 2026

## 1. Introducción y alcance

### 1.1 Propósito

Definir los requerimientos funcionales, no funcionales y reglas de negocio de un sistema que recibe pedidos en línea y los lleva por caja, cocina y reparto hasta la entrega.

### 1.2 Objetivos del negocio

- Recibir pedidos sin errores de precio, sin vender lo que no hay y sin duplicarlos.
- Que cada área vea en una sola pantalla qué le toca hacer y qué va tarde.
- Entregar en 45 minutos o menos desde que el cliente pide.
- Controlar el efectivo y dejar registro de quién hizo cada cosa.
- Que el sistema responda rápido desde la primera petición después de levantarlo.

### 1.3 Alcance

**Incluido:** un negocio con varias sucursales; menú con extras; entrega a domicilio y retiro en local; pago en efectivo, tarjeta y transferencia; factura electrónica; avisos por correo y WhatsApp; cocina; reparto; inventario por sucursal; cupones; cierre de caja; reportes; auditoría; interfaz web para escritorio, tableta y teléfono.

**Fuera de esta versión:** varios negocios en una misma instalación, aplicación móvil nativa, seguimiento del repartidor por GPS en vivo, notas de crédito y guías de remisión electrónicas. El plan indica en qué fase entra cada pendiente.

## 2. Perfiles de usuario

| Rol | Descripción | Permisos clave |
|---|---|---|
| Cliente | Compra en línea | Direcciones, cotizar, pedir, seguir y cancelar mientras esté pendiente |
| Caja | Recibe pedidos en su sucursal | Confirmar, rechazar, registrar transferencias, asignar repartidor, entregar retiros, cerrar caja |
| Cocina | Prepara en su sucursal | Empezar, marcar listo, ajustar inventario |
| Reparto | Entrega los pedidos de su sucursal | Tomar, salir, entregar y cobrar |
| Administración | Dirige el negocio | Todo, en todas las sucursales |
| Auditoría | Revisa, no modifica | Ventas, cierres, inventario, pedidos y registro de acciones |

## 3. Requerimientos funcionales

### 3.1 Acceso y clientes

- **RF-01 Registro e ingreso.** El cliente crea su cuenta. El personal solo lo crea administración. Nadie puede asignarse un rol.
- **RF-02 Direcciones.** El cliente guarda direcciones con referencia y coordenadas.

### 3.2 Catálogo

- **RF-03 Menú.** Productos por categoría con descripción, foto, precio y extras.
- **RF-04 Disponibilidad.** El menú muestra lo agotado en la sucursal elegida, al momento.
- **RF-05 Administración del catálogo.** Crear, editar y ocultar productos. Los pedidos anteriores conservan el nombre y el precio con que se compraron.

### 3.3 Pedidos

- **RF-06 Cotización.** Mostrar subtotal, descuento, envío según distancia, IVA y total antes de pedir.
- **RF-07 Creación.** Registrar el pedido con sus productos, extras, dirección, forma de pago, cupón y nota.
- **RF-08 Cupones.** De porcentaje o monto fijo, con mínimo de compra, vigencia y límite de usos.
- **RF-09 Estados.** El pedido sigue la máquina de estados de la sección 5. No se pueden saltar pasos.
- **RF-10 Seguimiento.** El cliente ve cada etapa con su hora y el tiempo frente a lo prometido.
- **RF-11 Cancelación.** Con motivo obligatorio y según el estado y el rol.
- **RF-12 Avisos.** Notificar al cliente en cada cambio de estado, por correo y WhatsApp.

### 3.4 Operación

- **RF-13 Tablero.** Pedidos en curso por etapa, del más antiguo al más nuevo, con los atrasados señalados y la acción de cada rol a un clic.
- **RF-14 Reparto.** El repartidor toma un pedido listo, o caja se lo asigna viendo cuántas entregas lleva cada uno.
- **RF-15 Inventario.** Existencias por sucursal, aviso de mínimos, ajustes con motivo y kardex.

### 3.5 Pagos y control

- **RF-16 Tarjeta.** El cliente paga en la página de PayPhone y el sistema verifica el resultado con PayPhone. Otra pasarela puede confirmar con un aviso firmado (webhook).
- **RF-17 Transferencia.** Caja registra el número de comprobante.
- **RF-18 Efectivo.** Se registra al entregar.
- **RF-19 Cierre de caja.** Cierre ciego por sucursal con cálculo de la diferencia.
- **RF-20 Reembolsos.** Identificar los pedidos cobrados que no se entregaron y marcar su reembolso.
- **RF-21 Reportes.** Ventas, IVA, formas de pago, productos más vendidos y tiempo promedio de entrega por periodo y sucursal.
- **RF-22 Auditoría.** Consultar quién hizo qué, cuándo y desde dónde.
- **RF-23 Factura electrónica.** Emitir, firmar y enviar la factura al SRI al entregar el pedido; consultarla, imprimirla y descargar su XML.
- **RF-24 Facturas rechazadas.** Ver el motivo y reintentar conservando el número.

## 4. Reglas de negocio

- **RN-01 El precio lo pone el servidor.** El cliente envía qué quiere y cuánto, nunca el precio ni el total.
- **RN-02 Una compra, un pedido.** Cada intento lleva una clave única (`Idempotency-Key`). Repetirlo devuelve el mismo pedido.
- **RN-03 Cálculo.** IVA sobre subtotal − descuento + envío. Todo en centavos enteros. La tasa es configurable (15 % por defecto).
- **RN-04 Sin sobreventa.** Nunca se vende más que las existencias, aunque compren varios a la vez.
- **RN-05 Devolución de existencias.** Al cancelar, el stock y el uso del cupón vuelven solo si la cocina no empezó a preparar.
- **RN-06 Pago antes de confirmar.** Un pedido con tarjeta o transferencia se confirma solo si está pagado.
- **RN-07 Plazo de pago.** Un pedido con tarjeta sin pagar se cancela a los 15 minutos. Si el pago llega después, queda por reembolsar.
- **RN-08 Cierre ciego.** Caja ingresa el efectivo contado antes de conocer el esperado. Cada cobro entra en un solo cierre.
- **RN-09 Historial inalterable.** El historial de estados y la auditoría no se pueden editar ni borrar, ni siquiera desde la base de datos.
- **RN-10 Un repartidor por pedido.** Cada repartidor lleva como máximo 3 entregas activas (configurable).
- **RN-11 Datos del cliente.** El repartidor ve nombre, teléfono y dirección solo cuando la entrega es suya. El personal ve solo su sucursal.
- **RN-12 Promesa de entrega.** 45 minutos desde que se recibe el pedido.
- **RN-13 Cobertura y horario.** No se aceptan pedidos con la sucursal cerrada ni a direcciones fuera de su radio.
- **RN-14 Numeración.** Las facturas son consecutivas por establecimiento, punto de emisión y ambiente, sin saltos ni repetidos.
- **RN-15 Datos del comprador.** Sin datos se factura a consumidor final, hasta un límite configurable ($50 por defecto). Por encima son obligatorios. La cédula se valida con su dígito verificador.

## 5. Máquina de estados

```mermaid
stateDiagram-v2
    [*] --> Pendiente: cliente pide
    Pendiente --> Confirmado: caja
    Pendiente --> Rechazado: caja
    Pendiente --> Cancelado: cliente, caja o sistema
    Confirmado --> En_preparación: cocina
    Confirmado --> Cancelado: caja
    En_preparación --> Listo: cocina
    Listo --> En_camino: reparto (a domicilio)
    Listo --> Entregado: caja (retiro en local)
    En_camino --> Entregado: reparto
    Entregado --> [*]
    Cancelado --> [*]
    Rechazado --> [*]
```

Administración puede ejecutar cualquier transición del diagrama y es la única que puede cancelar desde "En preparación" en adelante.

## 6. Requerimientos no funcionales

### 6.1 Rendimiento

- **RNF-01 Primera petición.** Tras levantar, el primer cliente no espera más que los siguientes: el sistema recibe tráfico solo después de calentarse.
- **RNF-02 Lecturas.** p95 menor a 200 ms en el servidor para menú y listas.
- **RNF-03 Crear pedido.** p95 menor a 400 ms en el servidor, sin esperar a servicios externos. Si el SRI, el correo o WhatsApp fallan, el pedido sigue su curso.
- **RNF-04 Escala.** La cantidad de consultas no crece con el número de filas mostradas.

### 6.2 Seguridad

- **RNF-05 Acceso.** Permisos por rol en cada ruta, tokens que vencen a las 8 horas y límite de intentos de ingreso.
- **RNF-06 Cifrado.** TLS en tránsito y cifrado en reposo, a cargo del proveedor de alojamiento. Claves con hash bcrypt.
- **RNF-07 Pagos.** Los avisos de la pasarela se aceptan solo con firma HMAC válida y de los últimos 5 minutos. El sistema no guarda datos de tarjetas.
- **RNF-08 Trazabilidad.** Cada acción que modifica datos queda registrada con usuario, fecha, IP y resultado, sin el contenido enviado.

### 6.3 Uso

- **RNF-09 Pantallas.** Funciona en escritorio, tableta y teléfono de 390 px sin desplazamiento horizontal de la página.
- **RNF-10 Conexión inestable.** Las lecturas y la creación de pedidos se reintentan solas sin duplicar.

## 7. Criterios de aceptación y estado

| Criterio | Cómo se comprueba | Estado |
|---|---|---|
| Ciclo completo del pedido | Prueba automática y recorrido en el navegador con los cuatro roles | Cumple |
| RN-02 y RN-04 con compras simultáneas | `npm run test:carga`, 4 procesos | Cumple |
| RNF-01 | `npm run test:carga`: de unos 108 ms a unos 33 ms en la primera petición | Cumple en local |
| RNF-04 | Prueba que compara consultas con 1 y 3 pedidos | Cumple |
| Todas las rutas privadas rechazan usuarios sin sesión | Prueba que recorre todas las rutas | Cumple |
| Documentación OpenAPI | `/docs/api` | Cumple |
| RNF-02 y RNF-03 en el servidor final | Medir con carga en el alojamiento elegido | Por medir |
| Mismas pruebas sobre PostgreSQL y Redis | `npm run test:postgres` | Cumple |
| Despliegue en contenedores | `npm run docker:demo` y arranque en modo producción | Cumple |
| RN-14 con entregas simultáneas | 5 entregas a la vez en Docker: números consecutivos | Cumple |
| RF-12 por correo | Correos recibidos en el buzón de prueba de Docker | Cumple; falta el SMTP del negocio |
| RF-12 por WhatsApp | Pruebas con respuestas simuladas | Falta cuenta y plantilla de Meta |
| RF-16 con PayPhone | Pruebas con respuestas simuladas | Falta cuenta de PayPhone Business |
| RF-23 generación y firma | Firma verificada con `xmlsec1`; cada total cuadra con el pedido | Cumple |
| RF-23 autorización del SRI | Conexión y consulta al ambiente de pruebas | Falta RUC autorizado y certificado `.p12` |
| Cobertura de 80 % en endpoints críticos | Requiere instalar Xdebug o PCOV | Por medir |
