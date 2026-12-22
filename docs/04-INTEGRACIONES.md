# Integraciones externas

El sistema funciona sin credenciales: cada integración tiene un modo de prueba. Para activarlas se completan variables, sin cambiar código. En local van en `backend/.env`; en Docker, en `.env` de la raíz. Después de cambiarlas hay que reiniciar.

| Integración | Sin credenciales | Con credenciales |
|---|---|---|
| Correo | Se escribe en el registro. En la demostración de Docker llega a un buzón de prueba | Se envía desde Gmail, por Brevo o por SMTP |
| WhatsApp | No se envía | Mensaje con plantilla aprobada |
| PayPhone | En local se simula el pago; en producción se oculta "Tarjeta" | El cliente paga en la página de PayPhone |
| Factura electrónica | Se genera y se firma con un certificado sin validez; no se envía | Se envía al SRI y se consulta la autorización |

## 1. Correo

Railway y otros alojamientos bloquean SMTP en sus planes básicos. Gmail y Brevo funcionan allí porque usan HTTPS.

### Con Gmail

1. En [script.google.com](https://script.google.com), crea un proyecto y pega [correo-gmail.gs](correo-gmail.gs).
2. Ejecuta la función `preparar` y autoriza el envío. El registro muestra la clave secreta.
3. Pulsa **Implementar > Nueva implementación > Aplicación web**. Ejecutar como: **Yo**. Acceso: **Cualquier persona**. Copia la dirección que termina en `/exec`.
4. Configura:

```
NOTIFY_CHANNELS=log,mail
MAIL_MAILER=google
GOOGLE_MAIL_URL=https://script.google.com/macros/s/.../exec
GOOGLE_MAIL_TOKEN=...
MAIL_FROM_NAME=Comanda
```

La dirección del script es pública, pero sin la clave no envía nada. Los clientes ven como remitente la cuenta de Gmail. Google permite unos 100 destinatarios al día.

### Con Brevo

1. Crea una cuenta gratuita en [brevo.com](https://www.brevo.com). Permite 300 correos al día.
2. En **Senders**, agrega el correo que enviará los mensajes y confírmalo con el código que llega.
3. En **SMTP & API**, en la pestaña **API keys**, crea una clave.
4. En **Security**, en **Authorized IPs**, desactiva el bloqueo de IP desconocidas para las claves API, porque la IP de Railway cambia.
5. Configura:

```
NOTIFY_CHANNELS=log,mail
MAIL_MAILER=brevo
BREVO_API_KEY=...
MAIL_FROM_ADDRESS=el-correo-confirmado
MAIL_FROM_NAME=Comanda
```

El sistema no escribe a las cuentas `@demo.test`, que no existen, y se detiene en 90 correos al día en total y 20 por destinatario. Con Brevo se puede subir con `MAIL_LIMITE_DIARIO` y `MAIL_LIMITE_POR_CORREO`. Sin un dominio propio, algunos mensajes pueden llegar a spam.

### Con SMTP

```
NOTIFY_CHANNELS=log,mail
MAIL_MAILER=smtp
MAIL_HOST=smtp.tu-proveedor.com
MAIL_PORT=587
MAIL_USERNAME=...
MAIL_PASSWORD=...
MAIL_FROM_ADDRESS=pedidos@tu-dominio.com
```

Se envía un correo en cada cambio de estado y otro con la factura, que lleva adjuntos el PDF y el XML. El PDF se genera desde el XML firmado e incluye la clave de acceso en código de barras. Con Gmail hace falta una contraseña de aplicación.

## 2. WhatsApp (Meta Cloud API)

1. Crea una aplicación en [developers.facebook.com](https://developers.facebook.com/docs/whatsapp/cloud-api/reference/messages) y registra el número del negocio.
2. Crea una plantilla de tipo utilidad llamada `estado_pedido`, en español, con tres variables: `Hola {{1}}, tu pedido {{2}} está: {{3}}. Gracias por tu compra.`
3. Cuando Meta la apruebe:

```
NOTIFY_CHANNELS=log,mail,whatsapp
WHATSAPP_TOKEN=...
WHATSAPP_PHONE_NUMBER_ID=...
```

Solo se escribe a celulares ecuatorianos válidos. Cada canal se reintenta por separado y un reintento no repite un mensaje ya enviado. Los fallos quedan en la tabla `notification_logs`.

## 3. PayPhone

1. Abre una cuenta en PayPhone Business y crea un usuario con rol Desarrollador.
2. Crea una aplicación de tipo **WEB**, con el dominio del sistema y esta URL de respuesta: `https://tu-dominio/api/v1/payments/payphone/return`
3. Configura:

```
APP_URL=https://tu-dominio
PAYPHONE_TOKEN=...
PAYPHONE_STORE_ID=...
```

Para probar en local, registra `http://localhost:8000`, usa ese mismo valor en `APP_URL` y abre el sistema con `localhost`, no con `127.0.0.1`.

```mermaid
sequenceDiagram
    Cliente->>Sistema: Pagar
    Sistema->>PayPhone: Prepare (monto y código único)
    PayPhone-->>Cliente: Página de pago
    Cliente->>PayPhone: Datos de la tarjeta
    PayPhone->>Sistema: Regreso del cliente con el id
    Sistema->>PayPhone: Confirm (¿se aprobó de verdad?)
    PayPhone-->>Sistema: Aprobado, monto y código
    Sistema-->>Cliente: Pedido pagado
```

- La dirección de regreso no prueba nada por sí sola: el resultado siempre se pregunta a PayPhone y se comparan el código y el monto.
- Si PayPhone no responde, se insiste desde la cola. PayPhone devuelve el dinero solo si no se confirma en 5 minutos.
- Si el pedido se canceló mientras el cliente pagaba, no se confirma, y por eso el cobro se revierte.
- El reembolso de un pago ya confirmado se hace en PayPhone, y aquí se marca como hecho.

Fuente: [botón de pago por redirección](https://docs.payphone.app/boton-de-pago-por-redireccion).

## 4. Factura electrónica (SRI)

Sigue la ficha técnica offline 2.32: formato de factura 1.1.0, clave de acceso de 49 dígitos con módulo 11 y firma XAdES-BES con RSA-SHA1.

1. Pide al SRI la autorización para emitir comprobantes electrónicos, primero en pruebas.
2. Consigue un certificado de firma en archivo `.p12`.
3. Configura:

```
SRI_MODE=pruebas
SRI_RUC=...
SRI_RAZON_SOCIAL=...
SRI_NOMBRE_COMERCIAL=...
SRI_DIR_MATRIZ=...
SRI_OBLIGADO_CONTABILIDAD=false
SRI_CERTIFICADO=C:/ruta/firma.p12
SRI_CERTIFICADO_CLAVE=...
```

En Docker, copia el archivo como `firma/firma.p12` y levanta con `docker compose -f compose.yaml -f compose.sri.yaml up -d --build`. El certificado llega como secreto de solo lectura.

4. Emite facturas en pruebas hasta que salgan "Autorizada". Luego cambia a `SRI_MODE=produccion`. Cada modo lleva su propia numeración.

Cada sucursal usa su número de establecimiento (001, 002…), que debe coincidir con el del RUC. Se cambia con `PUT /api/v1/admin/branches/{id}`, en los campos `sri_establishment` y `sri_emission_point`.

### Cómo se comporta

- La factura se emite **al entregar** el pedido. Por eso un pedido cancelado antes no necesita nota de crédito.
- El número se reserva en la misma transacción que la entrega: no hay saltos ni repetidos.
- Firmar y enviar ocurre en la cola. Si el SRI está caído, el repartidor no espera y el envío se reintenta cada minuto con el mismo archivo.
- Una factura rechazada muestra el motivo en la pantalla **Facturas**. Tras corregirlo, administración pulsa "Reintentar" y se conserva el número.
- Las compras de más de $50 exigen los datos del comprador. El límite está en `SRI_LIMITE_CONSUMIDOR_FINAL`, en centavos. **Confirma con tu contador que sigue vigente.**

### Si el certificado no abre

Algunos `.p12` usan un cifrado antiguo que OpenSSL 3 rechaza. Se convierten así; borra `temporal.pem` al terminar, porque contiene la clave privada:

```bash
openssl pkcs12 -legacy -in original.p12 -nodes -out temporal.pem
openssl pkcs12 -export -in temporal.pem -out firma.p12
```

## 5. Qué está comprobado

| Prueba | Resultado |
|---|---|
| Firma del XML verificada con `xmlsec1`, una herramienta independiente | Válida; si se altera un dato, la rechaza |
| Dígito verificador contra los ejemplos de la ficha técnica | Coincide |
| Consulta de autorización al servidor de pruebas del SRI | Responde y se interpreta |
| Correos por SMTP en Docker, con la factura en PDF y XML | Llegan al buzón de prueba |
| Envío por Gmail y por Brevo | Pasan las pruebas con respuestas simuladas |
| PayPhone y WhatsApp con respuestas simuladas, según su documentación | Pasan las pruebas automáticas |
| **Envío de una factura al SRI, cobro en PayPhone y mensaje de WhatsApp reales** | **Pendiente: requieren credenciales del negocio** |
