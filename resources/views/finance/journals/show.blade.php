@extends('index')
@section('title', $entry->number.' - TradeSyncERP')
@section('content')
<x-ts.page :title="$entry->number" :crumbs="['Journals' => route('journals.index'), $entry->number]">
    @if($sourceUrl)<x-slot:actions><a class="btn btn-primary" href="{{ $sourceUrl }}">Open document {{ $entry->reference }}</a></x-slot:actions> @endif
    <div class="card">
        <div class="card-body">
            <div class="row mb-3">
                <div class="col-md-3"><span class="text-muted d-block">Date</span>{{ $entry->entry_date->format('d M Y') }} ({{ $entry->period->name }})</div>
                <div class="col-md-3"><span class="text-muted d-block">Type</span>{{ $entry->type }}</div>
                <div class="col-md-3"><span class="text-muted d-block">Reference</span>{{ $entry->reference ?? '—' }}</div>
                <div class="col-md-3"><span class="text-muted d-block">Posted by</span>{{ $entry->creator?->name ?? 'System' }}, {{ $entry->created_at->format('d M Y H:i') }}</div>
                <div class="col-12 mt-3">{{ $entry->narration }}</div>
                @if($entry->reversalOf)<div class="col-12 mt-2">Reverses <a href="{{ route('journals.show', $entry->reversalOf) }}">{{ $entry->reversalOf->number }}</a></div>@endif
                @if($entry->reversedBy)<div class="col-12 mt-2">Reversed by <a href="{{ route('journals.show', $entry->reversedBy) }}">{{ $entry->reversedBy->number }}</a></div>@endif
            </div>
            @include('finance.journals._lines', ['lines' => $entry->lines, 'names' => $names])
        </div>
    </div>
</x-ts.page>
@endsection
