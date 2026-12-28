{{-- A light diagonal status word on every page of a document that is not posted, so a draft or a
     cancelled copy can't pass for the real one. Include right after <body>; pass $status. --}}
@if(! empty($status) && $status !== 'Posted')
<div class="pdf-watermark">{{ strtoupper($status) }}</div>
@endif
