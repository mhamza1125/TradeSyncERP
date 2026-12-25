{{-- Who did what to a document. Variable: $doc --}}
<div class="card"><div class="card-body"><div class="row g-3">
    <div class="col-6 col-md-3"><span class="text-muted d-block">Status</span><x-status-chip :status="$doc->doc_status" /></div>
    <div class="col-6 col-md-3"><span class="text-muted d-block">Entered by</span>{{ $doc->creator?->name ?? '—' }}</div>
    <div class="col-6 col-md-3"><span class="text-muted d-block">Approved by</span>{{ $doc->approvedBy ? $doc->approvedBy->name.', '.$doc->approved_at->format('d M Y') : '—' }}</div>
    <div class="col-6 col-md-3"><span class="text-muted d-block">Journal</span>
        @if($doc->journalEntry && auth()->user()->can('journals.index'))<a href="{{ route('journals.show', $doc->journalEntry) }}">{{ $doc->journalEntry->number }}</a>
        @else {{ $doc->journalEntry?->number ?? 'Not posted' }} @endif
        @if($doc->reversalEntry && auth()->user()->can('journals.index')) · reversed by <a href="{{ route('journals.show', $doc->reversalEntry) }}">{{ $doc->reversalEntry->number }}</a> @endif
    </div>
    @if($doc->status_reason)<div class="col-12"><span class="text-muted">{{ $doc->doc_status }}{{ $doc->reversed_on ? ' on '.$doc->reversed_on->format('d M Y') : '' }}, reason:</span> {{ $doc->status_reason }}</div>@endif
</div></div></div>
