@php
  $usd = fn (int $cents) => '$'.number_format($cents / 100, 2, ',', '.');
  $at = fn ($date, $format = 'd/m/Y H:i') => $date->copy()->setTimezone(config('delivery.timezone'))->format($format);
  $d = $close->difference_cents;
  [$result, $color] = match (true) {
      $d === 0 => ['La caja cuadra', '#17563f'],
      $d < 0 => ['Faltan '.$usd(-$d), '#b42318'],
      default => ['Sobran '.$usd($d), '#8a5a00'],
  };
  $max = max(1, $close->counted_cents, $close->expected_cents);
  $bars = [['Efectivo contado', $close->counted_cents, $color], ['Cobros en efectivo', $close->expected_cents, '#231a1f']];
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<style>
@include('pdf.style')
  .result { color: {{ $color }}; font-size: 25pt; }
  .bar { height: 11pt; background: #ebe5e8; }
  .bar div { height: 11pt; }
  .signs { margin-top: 58pt; page-break-inside: avoid; }
  .signs td { width: 45%; padding-top: 6pt; border-top: 1pt solid #161214; }
  .signs .gap { width: 10%; border: 0; }
</style>
</head>
<body>
<div class="footer">Documento interno de control de caja. No es un comprobante de venta.</div>
@include('pdf.head', ['image' => 'caja', 'name' => config('services.sri.trade_name'), 'title' => 'Cierre de caja', 'number' => $close->number(), 'date' => $at($close->created_at)])

<div class="paper">
  <div class="big result">{{ $result }}</div>
  <table style="margin-top:18pt">
    @foreach ($bars as [$label, $cents, $fill])
      <tr>
        <td style="width:24%;padding-bottom:8pt;vertical-align:middle">{{ $label }}</td>
        <td style="padding-bottom:8pt;vertical-align:middle"><div class="bar"><div style="width:{{ round($cents / $max * 100, 2) }}%;background:{{ $fill }}"></div></div></td>
        <td class="num big" style="width:20%;padding-bottom:8pt;vertical-align:middle;font-size:13pt">{{ $usd($cents) }}</td>
      </tr>
    @endforeach
  </table>
  <div class="dash" style="margin-top:8pt"></div>
  <table>
    <tr>
      <td style="width:34%;padding-right:14pt"><div class="label">Cerró la caja</div><div><strong>{{ $close->user->name }}</strong></div></td>
      <td style="width:33%;padding-right:14pt"><div class="label">Sucursal</div><div><strong>{{ $close->branch->name }}</strong></div><div class="muted">{{ $close->branch->address }}</div></td>
      <td><div class="label">Período</div><div><strong>{{ $previous ? 'Desde el '.$at($previous->created_at) : 'Primer cierre' }}</strong></div>@if ($previous)<div class="muted">Cierre {{ $previous->number() }}</div>@endif</td>
    </tr>
  </table>
  @if ($close->notes)
    <div style="margin-top:12pt;padding:7pt 10pt 8pt;background:#fff1cc">{{ $close->notes }}</div>
  @endif
  <div class="dash"></div>

  <table class="lines">
    <thead>
      <tr><th style="width:24%">Pedido</th><th style="width:26%">Cobrado el</th><th style="width:32%">Cobró</th><th class="num last" style="width:18%">Monto</th></tr>
    </thead>
    <tbody>
      @forelse ($close->payments as $p)
        <tr>
          <td><strong>{{ $p->order->number() }}</strong></td>
          <td>{{ $at($p->created_at) }}</td>
          <td>{{ $p->user?->name ?? 'Sistema' }}</td>
          <td class="num last">{{ $usd($p->amount_cents) }}</td>
        </tr>
      @empty
        <tr><td colspan="4" class="muted">No hubo cobros en efectivo en este período.</td></tr>
      @endforelse
    </tbody>
  </table>
  <table class="tag"><tr><td class="big">{{ $close->payments->count() }} {{ $close->payments->count() === 1 ? 'cobro' : 'cobros' }}</td><td class="big num">{{ $usd($close->expected_cents) }}</td></tr></table>
</div>
@include('pdf.torn')

<div class="after">
  <table class="signs">
    <tr><td><strong>{{ $close->user->name }}</strong><br><span class="muted">Entrega</span></td><td class="gap"></td><td>&nbsp;<br><span class="muted">Recibe</span></td></tr>
  </table>
</div>
</body>
</html>
