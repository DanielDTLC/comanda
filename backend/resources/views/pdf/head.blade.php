{{-- Cabecera con ilustración, riel y marca. Recibe: image, name, title, number, date --}}
<div class="ground"></div>
<div class="band"><img src="{{ \App\Support\Pdf::image($image) }}" alt=""></div>
<div class="rail"></div>
<div class="head">
  <table style="width:auto"><tr>
    <td style="padding-right:6pt"><img src="data:image/svg+xml;base64,{{ base64_encode('<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24"><path fill="#ffc94d" d="M4 2h16v20l-3-2-2.5 2-2.5-2-2.5 2L7 20l-3 2z"/><path stroke="#231a1f" stroke-width="2" d="M8 8h8M8 13h5"/></svg>') }}" width="22" height="22" alt=""></td>
    <td class="big brand" style="vertical-align:middle">{{ $name }}</td>
  </tr></table>
  <div class="big title">{{ $title }}</div>
  <div class="number"><strong>{{ $number }}</strong>, {{ $date }}</div>
</div>
