@php
  $logo = 'data:image/svg+xml;base64,'.base64_encode('<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24"><path fill="#8a1f4f" d="M4 2h16v20l-3-2-2.5 2-2.5-2-2.5 2L7 20l-3 2z"/><path stroke="#fff" stroke-width="2" d="M8 8h8M8 13h5"/></svg>');
@endphp
<table style="width:auto"><tr>
  <td style="padding-right:7pt"><img src="{{ $logo }}" width="26" height="26" alt=""></td>
  <td class="brand" style="vertical-align:middle">{{ $name }}</td>
</tr></table>
