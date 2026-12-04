@extends('mail.layout')
@php
  $f = $doc->infoFactura;
  $tax = $f->totalConImpuestos->totalImpuesto;
  $usd = fn ($v) => '$'.number_format((float) $v, 2, ',', '.');
  $total = $usd($f->importeTotal);
  $lines = [];
  foreach ($doc->detalles->detalle as $d) {
      $lines[] = [$photos[(string) $d->codigoPrincipal] ?? url('/img/correo/plato.png'), (int) $d->cantidad, $d->descripcion, null, $usd($d->precioTotalSinImpuesto)];
  }
  $dash = 'border-top:2px dashed #d9d3d6';
@endphp
@section('title', 'Tu factura está lista')
@section('subtitle', "Gracias por tu compra, {$customer}.")
@section('preview', "Factura {$invoice->number()} por {$total}. Va adjunta en PDF y XML.")
@section('content')
  @if ($invoice->mode !== 'produccion')
    <p style="margin:0 0 20px;padding:10px 14px;background:#fff1cc;color:#6b3a05;font-size:13px;line-height:19px"><strong>Sin validez tributaria.</strong> Es un documento de {{ $invoice->mode === 'demo' ? 'demostración' : 'prueba' }}.</p>
  @endif
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
    <tr>
      <td valign="top" style="padding:0 12px 18px 0"><span style="font-size:13px;color:#635a5f">Factura</span><br><strong>{{ $invoice->number() }}</strong></td>
      <td valign="top" align="right" style="padding:0 0 18px"><span style="font-size:13px;color:#635a5f">Fecha</span><br><strong>{{ $f->fechaEmision }}</strong></td>
    </tr>
    <tr>
      <td valign="top" style="padding:0 12px 18px 0"><span style="font-size:13px;color:#635a5f">Cliente</span><br><strong>{{ $f->razonSocialComprador }}</strong></td>
      <td valign="top" align="right" style="padding:0 0 18px"><span style="font-size:13px;color:#635a5f">Identificación</span><br><strong>{{ $f->identificacionComprador }}</strong></td>
    </tr>
  </table>
  <div style="{{ $dash }};padding-top:11px">@include('mail.items')</div>
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:11px;{{ $dash }}">
    <tr><td style="padding:14px 0 3px;color:#635a5f">Subtotal sin impuestos</td><td align="right" style="padding:14px 0 3px">{{ $usd($f->totalSinImpuestos) }}</td></tr>
    <tr><td style="padding:3px 0;color:#635a5f">IVA {{ (int) $doc->detalles->detalle[0]->impuestos->impuesto->tarifa }} %</td><td align="right" style="padding:3px 0">{{ $usd($tax->valor) }}</td></tr>
  </table>
  @include('mail.total', ['label' => 'Total'])
  <p style="margin:20px 0 0;font-size:13px;line-height:19px;color:#635a5f">En los adjuntos está la factura en PDF, para ver o imprimir, y en XML, que es el documento original.</p>
@endsection
