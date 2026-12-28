{{-- Field help as an (i) beside the label, shown on hover, focus or tap. Put it inside the <label>.
     Pass id to also give the text to screen readers: point the input's aria-describedby at it. --}}
@props(['text', 'id' => null])
<button type="button" class="ts-help" tabindex="0" data-bs-toggle="tooltip" data-bs-placement="top" title="{{ $text }}" aria-label="Help: {{ $text }}"><i class="feather-info" aria-hidden="true"></i></button>@if($id)<span id="{{ $id }}" class="visually-hidden">{{ $text }}</span>@endif
