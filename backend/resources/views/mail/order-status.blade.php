@extends('mail.layout')
@php $usd = fn (int $cents) => '$'.number_format($cents / 100, 2, ',', '.'); @endphp
@section('title', $title)
@section('preview', $body)
@section('content')
  <p style="margin:12px 0 0">{{ $body }}</p>
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:24px 0;font-size:15px;line-height:22px">
    @foreach ($order->items as $item)
      <tr>
        <td style="padding:10px 12px 10px 0;border-bottom:1px solid #eae5e7">{{ $item->quantity }} × {{ $item->name }}@if ($item->options)<br><span style="color:#635a5f;font-size:13px">{{ implode(', ', array_column($item->options, 'name')) }}</span>@endif</td>
        <td align="right" valign="top" style="padding:10px 0;border-bottom:1px solid #eae5e7;white-space:nowrap">{{ $usd($item->total_cents) }}</td>
      </tr>
    @endforeach
    <tr>
      <td style="padding:14px 0 0;font-weight:600">Total{{ $order->delivery_fee_cents ? ' con envío e IVA' : ' con IVA' }}</td>
      <td align="right" style="padding:14px 0 0;font-size:18px;font-weight:600;white-space:nowrap">{{ $usd($order->total_cents) }}</td>
    </tr>
  </table>
  <a href="{{ $url }}" style="display:inline-block;padding:12px 20px;background:#231a1f;color:#ffffff;border-radius:6px;font-weight:600;text-decoration:none">Ver el pedido</a>
@endsection
