@php
  $t = $doc->infoTributaria;
  $f = $doc->infoFactura;
  $tax = $f->totalConImpuestos->totalImpuesto;
  $rate = (int) $doc->detalles->detalle[0]->impuestos->impuesto->tarifa;
  $payments = ['01' => 'Efectivo', '16' => 'Tarjeta de débito', '19' => 'Tarjeta de crédito', '20' => 'Transferencia'];
  $usd = fn ($v) => '$'.number_format((float) $v, 2, ',', '.');
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<style>
@include('pdf.style')
  .notice { margin-top: 18pt; padding: 7pt 10pt; background: #fffbeb; color: #7a3a0c; font-size: 9pt; }
  .parties { margin-top: 20pt; }
  .fiscal { margin-top: 26pt; padding: 14pt 0 0; border-top: .6pt solid #eae5e7; page-break-inside: avoid; }
  .key { margin-top: 5pt; font-size: 9pt; letter-spacing: .4pt; }
</style>
</head>
<body>
<div class="footer">Representación impresa de la factura electrónica {{ $invoice->number() }}. El documento original es el archivo XML.</div>

<table>
  <tr>
    <td style="width:58%">
      @include('pdf.brand', ['name' => $t->nombreComercial])
      <div style="margin-top:11pt">
        {{ $t->razonSocial }}<br>
        RUC {{ $t->ruc }}<br>
        <span class="muted">Matriz: {{ $t->dirMatriz }}<br>
        Sucursal: {{ $f->dirEstablecimiento }}<br>
        Obligado a llevar contabilidad: {{ $f->obligadoContabilidad }}
        @if ((string) $t->contribuyenteRimpe)<br>{{ $t->contribuyenteRimpe }}@endif</span>
      </div>
    </td>
    <td class="num">
      <div class="title">Factura</div>
      <div class="number">{{ $invoice->number() }}</div>
      <div style="margin-top:8pt">Emitida el {{ $f->fechaEmision }}</div>
    </td>
  </tr>
</table>

@if ($invoice->mode !== 'produccion')
  <div class="notice"><strong>Sin validez tributaria.</strong> Documento de {{ $invoice->mode === 'demo' ? 'demostración, no enviado al SRI' : 'prueba, emitido en el ambiente de pruebas del SRI' }}.</div>
@endif

<table class="parties">
  <tr>
    <td style="width:58%;padding-right:20pt">
      <div class="label">Cliente</div>
      <strong>{{ $f->razonSocialComprador }}</strong><br>
      {{ $f->identificacionComprador }}
      @if ((string) $f->direccionComprador)<br>{{ $f->direccionComprador }}@endif
    </td>
    <td>
      <div class="label">Forma de pago</div>
      {{ $payments[(string) $f->pagos->pago->formaPago] ?? $f->pagos->pago->formaPago }}, {{ $usd($f->pagos->pago->total) }}
    </td>
  </tr>
</table>

<table class="lines">
  <thead>
    <tr><th style="width:8%">Cant.</th><th style="width:50%">Descripción</th><th class="num" style="width:14%">Precio</th><th class="num" style="width:14%">Descuento</th><th class="num last" style="width:14%">Total</th></tr>
  </thead>
  <tbody>
    @foreach ($doc->detalles->detalle as $d)
      <tr>
        <td>{{ (int) $d->cantidad }}</td>
        <td>{{ $d->descripcion }}<br><span class="muted" style="font-size:8pt">{{ $d->codigoPrincipal }}</span></td>
        <td class="num">{{ $usd($d->precioUnitario) }}</td>
        <td class="num">{{ (float) $d->descuento > 0 ? $usd($d->descuento) : '–' }}</td>
        <td class="num last">{{ $usd($d->precioTotalSinImpuesto) }}</td>
      </tr>
    @endforeach
  </tbody>
</table>

<table class="summary">
  <tr>
    <td style="width:58%;padding-right:20pt">
      <div class="label">Información adicional</div>
      @foreach ($doc->infoAdicional->campoAdicional as $field)
        {{ $field['nombre'] }}: {{ $field }}<br>
      @endforeach
    </td>
    <td>
      <table class="totals">
        <tr><td class="muted">Subtotal IVA {{ $rate }} %</td><td class="num">{{ $usd($tax->baseImponible) }}</td></tr>
        <tr><td class="muted">Subtotal sin impuestos</td><td class="num">{{ $usd($f->totalSinImpuestos) }}</td></tr>
        <tr><td class="muted">Descuento incluido</td><td class="num">{{ $usd($f->totalDescuento) }}</td></tr>
        <tr><td class="muted">IVA {{ $rate }} %</td><td class="num">{{ $usd($tax->valor) }}</td></tr>
        <tr><td class="muted" style="padding-bottom:9pt">Propina</td><td class="num">{{ $usd($f->propina) }}</td></tr>
        <tr class="total"><td>Total</td><td class="num">{{ $usd($f->importeTotal) }}</td></tr>
      </table>
    </td>
  </tr>
</table>

<div class="fiscal">
  <table>
    <tr>
      <td><div class="label">Número de autorización y clave de acceso</div></td>
      <td class="num muted" style="font-size:8.5pt">Ambiente: {{ (string) $t->ambiente === '2' ? 'producción' : 'pruebas' }}. Emisión: normal</td>
    </tr>
  </table>
  <div style="margin-top:5pt"><img src="{{ $barcode }}" style="width:100%;height:34pt" alt=""></div>
  <div class="key">{{ $t->claveAcceso }}</div>
  @if ($invoice->authorized_at)
    <div class="muted" style="margin-top:3pt;font-size:8.5pt">Autorizada el {{ $invoice->authorized_at->setTimezone(config('delivery.timezone'))->format('d/m/Y H:i') }}</div>
  @endif
</div>
</body>
</html>
