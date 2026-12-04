{{-- Tablas y estilos en línea: es lo que entienden Gmail y Outlook. Se lee completo aunque el correo bloquee las imágenes. --}}
@php
  $img = fn (string $name) => url("/img/correo/{$name}");
  $big = "font-family:'Bowlby One','Arial Black',Arial,sans-serif;font-weight:900";
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="color-scheme" content="light only">
  <title>@yield('title')</title>
  <style>
    @media (max-width: 480px) {
      .pad { padding-left: 20px !important; padding-right: 20px !important }
      .title { font-size: 27px !important; line-height: 32px !important }
      .pizza { width: 120px !important }
    }
  </style>
</head>
<body style="margin:0;padding:0;background:#efe8eb">
<div style="display:none;max-height:0;overflow:hidden">@yield('preview')</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" bgcolor="#efe8eb" style="background:#efe8eb">
  <tr><td align="center" style="padding:24px 12px 32px">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;font:15px/23px 'IBM Plex Sans',Arial,sans-serif;color:#161214;text-align:left">
      <tr><td bgcolor="#8a1f4f" style="background:#8a1f4f;border-radius:10px 10px 0 0">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
          <tr>
            <td class="pad" valign="middle" style="padding:26px 0 26px 32px">
              <table role="presentation" cellpadding="0" cellspacing="0"><tr>
                <td style="padding-right:8px"><img src="{{ $img('logo.png') }}" width="24" height="24" alt="" style="display:block;border:0"></td>
                <td style="{{ $big }};font-size:17px;line-height:24px;color:#ffffff">{{ config('services.sri.trade_name') }}</td>
              </tr></table>
              <h1 class="title" style="margin:16px 0 0;{{ $big }};font-size:34px;line-height:39px;color:#ffc94d">@yield('title')</h1>
              <p style="margin:8px 0 0;color:#ffffff">@yield('subtitle')</p>
            </td>
            <td width="200" align="right" valign="middle" class="pizza" style="width:200px"><img src="{{ $img('pizza.jpg') }}" width="200" class="pizza" alt="" style="display:block;width:200px;height:auto;border:0"></td>
          </tr>
        </table>
      </td></tr>
      <tr><td height="12" bgcolor="#d9d3d6" style="height:12px;background:#d9d3d6;font-size:0;line-height:0">&nbsp;</td></tr>
      <tr><td class="pad" bgcolor="#ffffff" style="padding:28px 32px 26px;background:#ffffff">
        @yield('content')
      </td></tr>
      <tr><td style="font-size:0;line-height:0"><img src="{{ $img('rasgado.png') }}" width="600" alt="" style="display:block;width:100%;height:auto;border:0"></td></tr>
      <tr><td class="pad" style="padding:14px 32px 0;font-size:13px;line-height:19px;color:#635a5f">Recibes este correo porque hiciste un pedido en {{ config('services.sri.trade_name') }}.</td></tr>
    </table>
  </td></tr>
</table>
</body>
</html>
