@php
  $t = $doc->infoTributaria;
  $f = $doc->infoFactura;
  $tax = $f->totalConImpuestos->totalImpuesto;
  $rate = (int) $doc->detalles->detalle[0]->impuestos->impuesto->tarifa;
  $payments = ['01' => 'Efectivo', '16' => 'Tarjeta de débito', '19' => 'Tarjeta de crédito', '20' => 'Transferencia'];
  $usd = fn ($v) => '$'.number_format((float) $v, 2, ',', '.');
  $compact = count($doc->detalles->detalle) > 3; // toda la carta en una factura todavía cabe en una hoja
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<style>
@include('pdf.style')
  .notice { margin-bottom: 15pt; padding: 6pt 10pt 7pt; background: #fff1cc; color: #6b3a05; font-size: 8.5pt; }
  .key { margin-top: 5pt; font-size: 8.5pt; letter-spacing: .4pt; }
  @if ($compact)
  .paper { padding: 14pt 22pt 10pt; }
  .notice { margin-bottom: 10pt; padding: 4pt 10pt 5pt; }
  .dash { margin: 9pt 0; }
  .lines td { padding: 3pt 8pt 3pt 0; }
  .thumb { width: 20pt; height: 20pt; }
  .totals td { padding: 1.5pt 0; }
  .tag td { padding: 6pt 12pt 10pt; }
  .after { padding-top: 9pt; }
  @endif
</style>
</head>
<body>
<div class="footer">Representación impresa de la factura {{ $invoice->number() }}. El original es el archivo XML. Créditos de las fotos en el menú en línea.</div>
@include('pdf.head', ['image' => 'factura', 'name' => $t->nombreComercial, 'title' => 'Factura', 'number' => $invoice->number(), 'date' => 'emitida el '.$f->fechaEmision])

<div class="paper">
  @if ($invoice->mode !== 'produccion')
    <div class="notice"><strong>Sin validez tributaria.</strong> Documento de {{ $invoice->mode === 'demo' ? 'demostración, no enviado al SRI' : 'prueba, emitido en el ambiente de pruebas del SRI' }}.</div>
  @endif
  <table>
    <tr>
      <td style="width:60%;padding-right:20pt">
        <div class="label">Cliente</div>
        <div style="font-size:13pt;font-weight:bold">{{ $f->razonSocialComprador }}</div>
        <div>{{ $f->identificacionComprador }}</div>
        @if ((string) $f->direccionComprador)<div>{{ $f->direccionComprador }}</div>@endif
      </td>
      <td>
        <div class="label">Forma de pago</div>
        <div style="font-size:13pt;font-weight:bold">{{ $payments[(string) $f->pagos->pago->formaPago] ?? $f->pagos->pago->formaPago }}</div>
        <div>{{ $usd($f->pagos->pago->total) }}</div>
      </td>
    </tr>
  </table>
  <div class="dash"></div>

  <table class="lines">
    <thead>
      <tr><th style="width:8%"></th><th style="width:7%">Cant.</th><th style="width:43%">Descripción</th><th class="num" style="width:14%">Precio</th><th class="num" style="width:14%">Descuento</th><th class="num last" style="width:14%">Total</th></tr>
    </thead>
    <tbody>
      @foreach ($doc->detalles->detalle as $d)
        <tr>
          <td><img class="thumb" src="{{ \App\Support\Pdf::image($thumbs[(string) $d->codigoPrincipal] ?? 'plato') }}" alt=""></td>
          <td><strong>{{ (int) $d->cantidad }}</strong></td>
          <td><strong>{{ $d->descripcion }}</strong>@if ($compact) @else<br>@endif<span class="muted" style="font-size:8pt">{{ $d->codigoPrincipal }}</span></td>
          <td class="num">{{ $usd($d->precioUnitario) }}</td>
          <td class="num">{{ (float) $d->descuento > 0 ? $usd($d->descuento) : '–' }}</td>
          <td class="num last">{{ $usd($d->precioTotalSinImpuesto) }}</td>
        </tr>
      @endforeach
    </tbody>
  </table>

  <div style="page-break-inside:avoid">
    <div class="dash" style="margin-top:8pt"></div>
    <table>
      <tr>
        <td style="width:52%;padding-right:24pt">
          <div class="label">Emite</div>
          <div><strong>{{ $t->razonSocial }}</strong></div>
          <div>RUC {{ $t->ruc }}</div>
          <div>Matriz: {{ $t->dirMatriz }}</div>
          <div>Sucursal: {{ $f->dirEstablecimiento }}</div>
          <div>Obligado a llevar contabilidad: {{ $f->obligadoContabilidad }}</div>
          @if ((string) $t->contribuyenteRimpe)<div>{{ $t->contribuyenteRimpe }}</div>@endif
          <div class="label" style="margin-top:9pt">Información adicional</div>
          @foreach ($doc->infoAdicional->campoAdicional as $field)
            <div>{{ $field['nombre'] }}: {{ $field }}</div>
          @endforeach
        </td>
        <td>
          <table class="totals">
            <tr><td class="muted">Subtotal IVA {{ $rate }} %</td><td class="num">{{ $usd($tax->baseImponible) }}</td></tr>
            <tr><td class="muted">Subtotal sin impuestos</td><td class="num">{{ $usd($f->totalSinImpuestos) }}</td></tr>
            <tr><td class="muted">Descuento incluido</td><td class="num">{{ $usd($f->totalDescuento) }}</td></tr>
            <tr><td class="muted">IVA {{ $rate }} %</td><td class="num">{{ $usd($tax->valor) }}</td></tr>
            <tr><td class="muted">Propina</td><td class="num">{{ $usd($f->propina) }}</td></tr>
          </table>
          <table class="tag"><tr><td class="big">Total</td><td class="big num">{{ $usd($f->importeTotal) }}</td></tr></table>
        </td>
      </tr>
    </table>
  </div>
</div>
@include('pdf.torn')

<div class="after" style="page-break-inside:avoid">
  <table>
    <tr>
      <td><div class="label">Número de autorización y clave de acceso</div></td>
      <td class="num muted" style="font-size:8.5pt">Ambiente: {{ (string) $t->ambiente === '2' ? 'producción' : 'pruebas' }}. Emisión: normal</td>
    </tr>
  </table>
  <div style="margin-top:3pt;padding:7pt 10pt 5pt;background:#fff"><img src="{{ $barcode }}" style="width:100%;height:32pt" alt=""><div class="key">{{ $t->claveAcceso }}</div></div>
  @if ($invoice->authorized_at)
    <div class="muted" style="margin-top:4pt;font-size:8.5pt">Autorizada el {{ $invoice->authorized_at->setTimezone(config('delivery.timezone'))->format('d/m/Y H:i') }}</div>
  @endif
</div>
</body>
</html>
