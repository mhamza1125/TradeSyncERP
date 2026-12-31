@extends('index')
@section('title', $title.' - TradeSyncERP')
@section('content')
<x-ts.page :title="$title" :crumbs="['Reports', $title]">
    <x-slot:actions>
        @if($report)
        <a class="btn btn-light-brand" target="_blank" href="{{ request()->fullUrlWithQuery(['format' => 'pdf']) }}"><i class="feather-download me-2"></i>PDF</a>
        <a class="btn btn-light-brand" href="{{ request()->fullUrlWithQuery(['format' => 'csv']) }}"><i class="feather-file-text me-2"></i>Excel (CSV)</a>
        @endif
    </x-slot:actions>
    <form method="GET" class="card"><div class="card-body"><div class="row align-items-end">
        @if(in_array('party', $filters))<x-ts.field name="party_id" type="select" label="Name" :options="$options" empty="— Choose —" :value="request('party_id')" required col="col-md-4" />@endif
        @if(in_array('ledger', $filters))<x-ts.field name="ledger_account_id" type="select" label="Account" :options="$options" empty="— Choose —" :value="request('ledger_account_id')" required col="col-md-4" />@endif
        @if(in_array('cash', $filters))<x-ts.field name="account_id" type="select" label="Cash or bank account" :options="$options" empty="— Choose —" :value="request('account_id')" required col="col-md-4" />@endif
        @if(in_array('employee', $filters))<x-ts.field name="employee_id" type="select" label="Employee" :options="$employees" empty="All employees" :value="request('employee_id')" col="col-md-3" />@endif
        @if(in_array('department', $filters))<x-ts.field name="department_id" type="select" label="Department" :options="$departments" empty="All departments" :value="request('department_id')" col="col-md-3" />@endif
        @if(in_array('from', $filters))<x-ts.field name="from" type="date" label="From" :value="$from" col="col-6 col-md-2" />@endif
        <x-ts.field name="to" type="date" :label="in_array('from', $filters) ? 'To' : 'On'" :value="$to" col="col-6 col-md-2" />
        @if(in_array('level', $filters))<x-ts.field name="level" type="select" label="Detail" :options="[1 => 'Main groups', 2 => 'Groups', 9 => 'All accounts']" :value="request('level', 9)" col="col-6 col-md-2" />@endif
        @if($mayDraft ?? false)<x-ts.field name="drafts" type="check" label="Include drafts" :value="request('drafts')" col="col-6 col-md-2" help="Shows the report as if every draft were already posted. Nothing is posted." />@endif
        <div class="col-6 col-md-2 mb-3"><button class="btn btn-primary w-100">Show</button></div>
    </div></div></form>
    @if(! $report)
        <div class="card"><div class="card-body text-muted text-center py-5">Choose a name or account to see this report.</div></div>
    @else
        @if($waiting ?? 0)
        <div class="alert alert-warning py-2">{{ $waiting }} {{ Str::plural('document', $waiting) }} dated up to {{ date('d M Y', strtotime($to)) }} {{ $waiting === 1 ? 'is' : 'are' }} not posted, so not in this report.
            <a href="{{ request()->fullUrlWithQuery(['drafts' => 1]) }}">Show the report with drafts</a>@can('vouchers.index') · <a href="{{ route('vouchers.index', ['status' => 'Draft']) }}">Draft vouchers</a>@endcan</div>
        @endif
        @foreach($report->notes as $note)
        <div class="alert {{ $report->agrees ? 'alert-light border' : 'alert-danger' }} py-2">{{ $note }}</div>
        @endforeach
        <div class="card">
            <div class="card-header"><h5 class="card-title">{{ $report->title }}</h5><span class="text-muted">{{ $report->subtitle }}</span></div>
            <div class="card-body p-0"><div class="table-responsive"><table class="table table-sm table-hover mb-0">
                <thead><tr>@foreach($report->columns as $k => $c)<th @class(['text-end' => $report->isMoney($k)])>{{ $c[0] }}</th>@endforeach</tr></thead>
                <tbody>
                @forelse($rows as $row)
                    <tr @class(['fw-bold' => $row['style'], 'table-light' => $row['style'] === 'total']) @if(in_array('level', $filters)) data-level="{{ $row['style'] === 'total' ? -1 : $row['level'] }}" @endif>
                    @foreach($report->columns as $k => $c)
                        @php $text = $report->text($row, $k); @endphp
                        <td @class(['text-end' => $report->isMoney($k), 'text-nowrap' => $c[1] !== 'text' || $k === 'document', 'text-wrap' => $c[1] === 'text' && $k !== 'document']) @if($loop->first && $row['level']) style="padding-left: {{ $row['level'] * 1.25 + 1.4 }}rem" @endif>@if($loop->first && $row['style'] === 'group')<button type="button" class="btn btn-link d-inline p-0 me-1 fw-bold text-dark text-decoration-none" data-fold aria-expanded="true" title="Show or hide the accounts under it">−</button>@endif @if($row['url'] && $text !== '' && ($k === 'document' || $k === 'party' || $k === 'account'))<a href="{{ $row['url'] }}">{{ $text }}</a>@else{{ $text }}@endif</td>
                    @endforeach
                    </tr>
                @empty <x-ts.empty :cols="count($report->columns)" text="Nothing to show for these dates." />
                @endforelse
                </tbody>
            </table></div></div>
            @if(count($report->rows) > count($rows))<div class="card-footer text-danger">Only the first {{ count($rows) }} of {{ count($report->rows) }} lines are shown. Choose fewer days, or download the CSV for all of them.</div>@endif
        </div>
    @endif
</x-ts.page>
@endsection
@push('scripts')
<script>
// Fold a group: hide every following row that is deeper than it.
document.addEventListener('click', function (e) {
    var button = e.target.closest('[data-fold]');
    if (!button) return;
    var row = button.closest('tr'), level = +row.dataset.level, open = button.getAttribute('aria-expanded') === 'true';
    button.setAttribute('aria-expanded', String(!open));
    button.textContent = open ? '+' : '−';
    for (var next = row.nextElementSibling; next && +next.dataset.level > level; next = next.nextElementSibling) {
        next.hidden = open;
        var inner = next.querySelector('[data-fold]');
        if (inner) { inner.setAttribute('aria-expanded', String(!open)); inner.textContent = open ? '+' : '−'; }
    }
});
</script>
@endpush
