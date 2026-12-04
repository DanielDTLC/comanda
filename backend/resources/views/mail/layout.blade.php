{{-- Tablas y estilos en línea: es lo que entienden Gmail y Outlook --}}
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>@yield('title')</title>
</head>
<body style="margin:0;padding:0;background:#f9f5f7">
<div style="display:none;max-height:0;overflow:hidden">@yield('preview')</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f9f5f7">
  <tr><td align="center" style="padding:32px 16px">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px;font:15px/23px 'IBM Plex Sans',Arial,sans-serif;color:#161214;text-align:left">
      <tr><td style="padding:0 0 16px;font-size:18px;font-weight:600;color:#8a1f4f">{{ config('services.sri.trade_name') }}</td></tr>
      <tr><td style="padding:32px 28px;background:#ffffff;border:1px solid #eae5e7;border-radius:8px">
        <h1 style="margin:0;font-size:24px;line-height:31px;font-weight:600">@yield('title')</h1>
        @yield('content')
      </td></tr>
      <tr><td style="padding:16px 0 0;font-size:13px;line-height:19px;color:#635a5f">Recibes este correo porque hiciste un pedido en {{ config('services.sri.trade_name') }}.</td></tr>
    </table>
  </td></tr>
</table>
</body>
</html>
