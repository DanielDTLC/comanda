// Envía los correos de Comanda desde tu Gmail. Se pega en https://script.google.com (pasos en docs/04-INTEGRACIONES.md).
// Solo pide permiso para enviar correos: no puede leer tu buzón.

// Ejecútala UNA vez: autoriza el envío y muestra la clave que va en Railway como GOOGLE_MAIL_TOKEN.
function preparar() {
  const props = PropertiesService.getScriptProperties();
  if (!props.getProperty('TOKEN')) {
    props.setProperty('TOKEN', (Utilities.getUuid() + Utilities.getUuid()).replace(/-/g, ''));
  }
  console.log('GOOGLE_MAIL_TOKEN=' + props.getProperty('TOKEN'));
  console.log('Correos disponibles hoy: ' + MailApp.getRemainingDailyQuota());
}

function doPost(e) {
  try {
    const mail = JSON.parse(e.postData.contents);
    const token = PropertiesService.getScriptProperties().getProperty('TOKEN');
    if (!token || mail.token !== token) return responder({ ok: false, error: 'Clave incorrecta' });

    // Si el sistema reintenta porque no recibió la respuesta, no se envía dos veces
    const cache = CacheService.getScriptCache();
    if (cache.get(mail.id)) return responder({ ok: true, repetido: true });

    MailApp.sendEmail({
      to: mail.to,
      subject: mail.subject,
      body: mail.text,
      htmlBody: mail.html,
      name: mail.name,
      attachments: mail.attachments.map((a) => Utilities.newBlob(Utilities.base64Decode(a.data), a.type, a.name)),
    });
    cache.put(mail.id, '1', 21600);
    return responder({ ok: true });
  } catch (error) {
    return responder({ ok: false, error: String(error) });
  }
}

function responder(data) {
  return ContentService.createTextOutput(JSON.stringify(data)).setMimeType(ContentService.MimeType.JSON);
}
