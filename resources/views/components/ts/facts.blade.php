{{-- The facts of a record: label over value in a tight grid. items = [label => value]; a null or ''
     value shows "—". Labels in $wide (e.g. Remarks, Address) take a whole row. Values are escaped;
     pass an HtmlString (e.g. a link or <x-status-chip>) for markup. --}}
@props(['items' => [], 'wide' => []])
<dl {{ $attributes->merge(['class' => 'ts-facts']) }}>
    @foreach($items as $label => $value)
        <div @class(['ts-facts-wide' => in_array($label, $wide, true)])>
            <dt>{{ $label }}</dt>
            <dd @class(['text-muted' => $value === null || $value === ''])>{{ $value === null || $value === '' ? '—' : $value }}</dd>
        </div>
    @endforeach
    {{ $slot }}
</dl>
