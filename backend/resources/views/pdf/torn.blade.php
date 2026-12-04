@php
  $teeth = implode('', array_map(fn ($i) => 'L'.($i * 8 + 4).' 6L'.($i * 8 + 8).' 0', range(0, 63)));
@endphp
<div class="torn"><img src="data:image/svg+xml;base64,{{ base64_encode('<svg xmlns="http://www.w3.org/2000/svg" width="512" height="6" viewBox="0 0 512 6" preserveAspectRatio="none"><path fill="#ffffff" d="M0 0'.$teeth.'Z"/></svg>') }}" alt=""></div>
