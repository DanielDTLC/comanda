{{-- Platos con su foto. Recibe: lines = [[foto, cantidad, nombre, detalle, precio]] --}}
<table role="presentation" width="100%" cellpadding="0" cellspacing="0">
  @foreach ($lines as [$photo, $quantity, $name, $detail, $price])
    <tr>
      <td width="64" style="width:64px;padding:7px 0"><img src="{{ $photo }}" width="50" height="50" alt="" style="display:block;width:50px;height:50px;border:0;border-radius:25px"></td>
      <td style="padding:7px 12px 7px 0"><strong>{{ $quantity }} × {{ $name }}</strong>@if ($detail)<br><span style="color:#635a5f;font-size:13px;line-height:18px">{{ $detail }}</span>@endif</td>
      <td align="right" style="padding:7px 0;white-space:nowrap">{{ $price }}</td>
    </tr>
  @endforeach
</table>
