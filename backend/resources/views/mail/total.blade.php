{{-- Total y botón hacia el pedido. Recibe: label, total, url --}}
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:14px 0 22px">
  <tr>
    <td bgcolor="#ffc94d" style="padding:14px 18px;background:#ffc94d;font-weight:600">{{ $label }}</td>
    <td bgcolor="#ffc94d" align="right" style="padding:14px 18px;background:#ffc94d;font-family:'Bowlby One','Arial Black',Arial,sans-serif;font-weight:900;font-size:24px;line-height:28px;white-space:nowrap">{{ $total }}</td>
  </tr>
</table>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
  <td align="center" bgcolor="#8a1f4f" style="background:#8a1f4f;border-radius:6px"><a href="{{ $url }}" style="display:block;padding:15px 20px;color:#ffffff;font-size:16px;font-weight:600;text-decoration:none">Ver el pedido</a></td>
</tr></table>
