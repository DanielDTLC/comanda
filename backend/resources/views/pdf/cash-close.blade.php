@php
  $usd = fn (int $cents) => '$'.number_format($cents / 100, 2, ',', '.');
  $at = fn ($date, $format = 'd/m/Y H:i') => $date->copy()->setTimezone(config('delivery.timezone'))->format($format);
  $d = $close->difference_cents;
  $result = $d === 0 ? 'La caja cuadra' : ($d < 0 ? 'Faltan '.$usd(-$d) : 'Sobran '.$usd($d));
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<style>
@include('pdf.style')
  .result { margin-top: 22pt; padding: 11pt 14pt 13pt; background: {{ $d === 0 ? '#e7f6ec' : ($d < 0 ? '#fdecea' : '#fffbeb') }}; color: {{ $d === 0 ? '#14532d' : ($d < 0 ? '#9b1c1c' : '#7a3a0c') }}; font-size: 17pt; font-weight: bold; line-height: 1; }
  .signs { margin-top: 62pt; page-break-inside: avoid; }
  .signs td { width: 45%; padding-top: 6pt; border-top: .8pt solid #161214; }
  .signs .gap { width: 10%; border: 0; }
</style>
</head>
<body>
<div class="footer">Documento interno de control de caja. No es un comprobante de venta.</div>

<table>
  <tr>
    <td style="width:58%">
      @include('pdf.brand', ['name' => config('services.sri.trade_name')])
      <div style="margin-top:11pt">{{ $close->branch->name }}<br><span class="muted">{{ $close->branch->address }}</span></div>
    </td>
    <td class="num">
      <div class="title">Cierre de caja</div>
      <div class="number">{{ $close->number() }}</div>
      <div style="margin-top:8pt">{{ $at($close->created_at) }}</div>
    </td>
  </tr>
</table>

<div class="result">{{ $result }}</div>

<table class="summary">
  <tr>
    <td style="width:58%;padding-right:20pt">
      <div class="label">Cerró la caja</div>
      <div><strong>{{ $close->user->name }}</strong></div>
      <div class="label" style="margin-top:10pt">Período</div>
      <div>{{ $previous ? 'Desde el cierre '.$previous->number().', '.$at($previous->created_at) : 'Primer cierre de la sucursal' }}</div>
      @if ($close->notes)
        <div class="label" style="margin-top:10pt">Observación</div>
        <div>{{ $close->notes }}</div>
      @endif
    </td>
    <td>
      <table class="totals">
        <tr><td class="muted">Efectivo contado</td><td class="num">{{ $usd($close->counted_cents) }}</td></tr>
        <tr><td class="muted" style="padding-bottom:9pt">Cobros en efectivo</td><td class="num">{{ $usd($close->expected_cents) }}</td></tr>
        <tr class="total"><td>Diferencia</td><td class="num">{{ $d < 0 ? '−' : '' }}{{ $usd(abs($d)) }}</td></tr>
      </table>
    </td>
  </tr>
</table>

<table class="lines">
  <thead>
    <tr><th style="width:24%">Pedido</th><th style="width:26%">Cobrado el</th><th style="width:32%">Cobró</th><th class="num last" style="width:18%">Monto</th></tr>
  </thead>
  <tbody>
    @forelse ($close->payments as $p)
      <tr>
        <td>{{ $p->order->number() }}</td>
        <td>{{ $at($p->created_at) }}</td>
        <td>{{ $p->user?->name ?? 'Sistema' }}</td>
        <td class="num last">{{ $usd($p->amount_cents) }}</td>
      </tr>
    @empty
      <tr><td colspan="4" class="muted">No hubo cobros en efectivo en este período.</td></tr>
    @endforelse
  </tbody>
</table>

<table class="signs">
  <tr><td>{{ $close->user->name }}<br><span class="muted">Entrega</span></td><td class="gap"></td><td>&nbsp;<br><span class="muted">Recibe</span></td></tr>
</table>
</body>
</html>
