@extends('mail.layout')
@php
  $usd = fn (int $cents) => '$'.number_format($cents / 100, 2, ',', '.');
  $lines = $order->items->map(fn ($i) => [$i->product->mailPhoto(), $i->quantity, $i->name, implode(', ', array_column($i->options ?? [], 'name')), $usd($i->total_cents)]);
@endphp
@section('title', $title)
@section('subtitle', $order->number())
@section('preview', $body)
@section('content')
  <p style="margin:0 0 22px;font-size:16px;line-height:25px">Hola, {{ $order->customer->name }}. {{ $lead }}</p>
  @if ($step !== false)
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 8px"><tr>
      @foreach ($steps as $i => [$icon, $label])
        @if ($i)
          <td style="font-size:0;line-height:0"><div style="height:4px;background:{{ $i <= $step ? '#8a1f4f' : '#ece6e9' }}">&nbsp;</div></td>
        @endif
        <td width="38" style="width:38px"><img src="{{ url("/img/correo/paso-{$icon}-".($i < $step ? 'hecho' : ($i === $step ? 'ahora' : 'falta')).'.png') }}" width="38" height="38" alt="" style="display:block;border:0"></td>
      @endforeach
    </tr></table>
    <p style="margin:0 0 22px;font-size:13px;line-height:19px;color:#635a5f">Paso {{ $step + 1 }} de {{ count($steps) }}: <strong style="color:#161214">{{ $steps[$step][1] }}</strong>@isset($steps[$step + 1]). Sigue: {{ mb_strtolower($steps[$step + 1][1]) }}@endisset</p>
  @endif
  <div style="border-top:2px dashed #d9d3d6;padding-top:11px">@include('mail.items')</div>
  @include('mail.total', ['label' => $order->delivery_fee_cents ? 'Total con envío e IVA' : 'Total con IVA', 'total' => $usd($order->total_cents)])
@endsection
