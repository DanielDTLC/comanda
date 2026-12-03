{{-- Representacion impresa (RIDE). Lee el XML firmado: lo impreso no puede diferir de lo enviado al SRI. --}}
@php
  $t = $doc->infoTributaria;
  $f = $doc->infoFactura;
  $tax = $f->totalConImpuestos->totalImpuesto;
  $payments = ['01' => 'Efectivo', '16' => 'Tarjeta de débito', '19' => 'Tarjeta de crédito', '20' => 'Transferencia'];
  $cell = 'padding:8px 6px;border-top:1px solid #eae5e7;vertical-align:top;';
  $num = $cell.'text-align:right;white-space:nowrap;';
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Factura {{ $invoice->number() }}</title>
</head>
<body style="margin:0;padding:24px;background:#fff;color:#161214;font:14px/20px Arial,sans-serif">
<div style="max-width:720px;margin:0 auto">
  @if ($invoice->mode !== 'produccion')
    <p style="margin:0 0 16px;padding:10px 12px;background:#fffbeb;border:1px solid #f4e3b0;color:#7a3a0c"><strong>SIN VALIDEZ TRIBUTARIA.</strong> Documento de {{ $invoice->mode === 'demo' ? 'demostración, no enviado al SRI' : 'prueba' }}.</p>
  @endif
  <h1 style="margin:0;font-size:24px;line-height:30px">Factura {{ $invoice->number() }}</h1>
  <p style="margin:4px 0 20px">
    <strong>{{ $t->razonSocial }}</strong><br>
    {{ $t->nombreComercial }}, RUC {{ $t->ruc }}<br>
    Matriz: {{ $t->dirMatriz }}. Sucursal: {{ $f->dirEstablecimiento }}<br>
    Obligado a llevar contabilidad: {{ $f->obligadoContabilidad }}
    @if ((string) $t->contribuyenteRimpe)<br>{{ $t->contribuyenteRimpe }}@endif
  </p>
  <p style="margin:0 0 20px">
    Número de autorización y clave de acceso:<br><span style="font-family:monospace;word-break:break-all">{{ $t->claveAcceso }}</span><br>
    @if ($invoice->authorized_at)Autorizada: {{ $invoice->authorized_at->setTimezone(config('delivery.timezone'))->format('d/m/Y H:i') }}<br>@endif
    Ambiente: {{ (string) $t->ambiente === '2' ? 'producción' : 'pruebas' }}. Emisión: normal
  </p>
  <p style="margin:0 0 20px">
    Cliente: <strong>{{ $f->razonSocialComprador }}</strong><br>
    Identificación: {{ $f->identificacionComprador }}<br>
    @if ((string) $f->direccionComprador)Dirección: {{ $f->direccionComprador }}<br>@endif
    Fecha de emisión: {{ $f->fechaEmision }}
  </p>
  <table style="width:100%;border-collapse:collapse;font-size:14px">
    <tr style="text-align:left"><th style="padding:6px">Cant.</th><th style="padding:6px">Descripción</th><th style="padding:6px;text-align:right">P. unitario</th><th style="padding:6px;text-align:right">Descuento</th><th style="padding:6px;text-align:right">Total</th></tr>
    @foreach ($doc->detalles->detalle as $d)
      <tr><td style="{{ $cell }}">{{ (int) $d->cantidad }}</td><td style="{{ $cell }}">{{ $d->descripcion }}<br><small style="color:#635a5f">{{ $d->codigoPrincipal }}</small></td><td style="{{ $num }}">{{ $d->precioUnitario }}</td><td style="{{ $num }}">{{ $d->descuento }}</td><td style="{{ $num }}">{{ $d->precioTotalSinImpuesto }}</td></tr>
    @endforeach
  </table>
  <table style="width:300px;margin:16px 0 0 auto;border-collapse:collapse;font-size:14px">
    <tr><td style="{{ $cell }}">Subtotal sin impuestos</td><td style="{{ $num }}">{{ $f->totalSinImpuestos }}</td></tr>
    <tr><td style="{{ $cell }}">Descuento</td><td style="{{ $num }}">{{ $f->totalDescuento }}</td></tr>
    <tr><td style="{{ $cell }}">IVA {{ (int) $doc->detalles->detalle[0]->impuestos->impuesto->tarifa }} %</td><td style="{{ $num }}">{{ $tax->valor }}</td></tr>
    <tr style="font-weight:bold;font-size:16px"><td style="{{ $cell }}">Total USD</td><td style="{{ $num }}">{{ $f->importeTotal }}</td></tr>
  </table>
  <p style="margin:20px 0 0">Forma de pago: {{ $payments[(string) $f->pagos->pago->formaPago] ?? $f->pagos->pago->formaPago }}</p>
  @foreach ($doc->infoAdicional->campoAdicional as $field)
    <p style="margin:0">{{ $field['nombre'] }}: {{ $field }}</p>
  @endforeach
</div>
</body>
</html>
