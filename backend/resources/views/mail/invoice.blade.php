@extends('mail.layout')
@php
  $f = $doc->infoFactura;
  $total = '$'.number_format((float) $f->importeTotal, 2, ',', '.');
  $rows = ['Factura' => $invoice->number(), 'Fecha' => $f->fechaEmision, 'Cliente' => $f->razonSocialComprador, 'Identificación' => $f->identificacionComprador];
@endphp
@section('title', 'Tu factura está lista')
@section('preview', "Factura {$invoice->number()} por {$total}")
@section('content')
  <p style="margin:12px 0 0">Gracias por tu compra. Adjuntamos la factura en PDF y su archivo XML.</p>
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:24px 0 0;font-size:15px;line-height:22px">
    @foreach ($rows as $label => $value)
      <tr>
        <td valign="top" style="padding:10px 12px 10px 0;border-bottom:1px solid #eae5e7;color:#635a5f">{{ $label }}</td>
        <td align="right" style="padding:10px 0;border-bottom:1px solid #eae5e7">{{ $value }}</td>
      </tr>
    @endforeach
    <tr>
      <td style="padding:14px 0 0;font-weight:600">Total</td>
      <td align="right" style="padding:14px 0 0;font-size:18px;font-weight:600">{{ $total }}</td>
    </tr>
  </table>
  @if ($invoice->mode !== 'produccion')
    <p style="margin:24px 0 0;padding:10px 12px;background:#fffbeb;color:#7a3a0c;font-size:13px;line-height:19px"><strong>Sin validez tributaria.</strong> Es un documento de {{ $invoice->mode === 'demo' ? 'demostración' : 'prueba' }}.</p>
  @endif
@endsection
