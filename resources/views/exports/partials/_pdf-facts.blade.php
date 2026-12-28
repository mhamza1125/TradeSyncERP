{{-- The facts of a record for print: label over value in a boxed grid, $cols per row (default 4),
     like <x-ts.facts> on screen. $items = [label => value]; empty values are left out.
     Labels in $wide (e.g. Remarks) take a full row underneath. --}}
@php
    $cols = $cols ?? 4;
    $wide = $wide ?? [];
    $items = collect($items)->reject(fn ($v) => $v === null || $v === '');
    [$wideItems, $gridItems] = $items->partition(fn ($v, $k) => in_array($k, $wide, true));
@endphp
<table class="pdf-facts">
    @foreach($gridItems->chunk($cols) as $row)
    <tr>
        @foreach($row as $label => $value)<td style="width:{{ 100 / $cols }}%"><div class="pfa-label">{{ $label }}</div><div class="pfa-value">{{ $value }}</div></td>@endforeach
        @for($i = $row->count(); $i < $cols; $i++)<td style="width:{{ 100 / $cols }}%"></td>@endfor
    </tr>
    @endforeach
    @foreach($wideItems as $label => $value)
    <tr><td colspan="{{ $cols }}"><div class="pfa-label">{{ $label }}</div><div class="pfa-value pfa-text">{{ $value }}</div></td></tr>
    @endforeach
</table>
