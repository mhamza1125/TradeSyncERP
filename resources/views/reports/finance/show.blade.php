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
    <form method="GET" class="card"><div class="card-body pb-0"><div class="row align-items-end">
        @if(in_array('party', $filters))<x-ts.field name="party_id" type="select" label="Name" :options="$options" empty="— Choose —" :value="request('party_id')" required col="col-md-4" />@endif
        @if(in_array('ledger', $filters))<x-ts.field name="ledger_account_id" type="select" label="Account" :options="$options" empty="— Choose —" :value="request('ledger_account_id')" required col="col-md-4" />@endif
        @if(in_array('cash', $filters))<x-ts.field name="account_id" type="select" label="Cash or bank account" :options="$options" empty="— Choose —" :value="request('account_id')" required col="col-md-4" />@endif
        @if(in_array('from', $filters))<x-ts.field name="from" type="date" label="From" :value="$from" col="col-6 col-md-2" />@endif
        <x-ts.field name="to" type="date" :label="in_array('from', $filters) ? 'To' : 'On'" :value="$to" col="col-6 col-md-2" />
        @if(in_array('level', $filters))<x-ts.field name="level" type="select" label="Detail" :options="[1 => 'Main groups', 2 => 'Groups', 9 => 'All accounts']" :value="request('level', 9)" col="col-6 col-md-2" />@endif
        <div class="col-6 col-md-2 mb-3"><button class="btn btn-primary w-100">Show</button></div>
    </div></div></form>
    @if(! $report)
        <div class="card"><div class="card-body text-muted text-center py-5">Choose a name or account to see this report.</div></div>
    @else
        @foreach($report->notes as $note)
        <div class="alert {{ $report->agrees ? 'alert-light border' : 'alert-danger' }} py-2">{{ $note }}</div>
        @endforeach
        <div class="card">
            <div class="card-header"><h5 class="card-title">{{ $report->title }}</h5><span class="text-muted">{{ $report->subtitle }}</span></div>
            <div class="card-body p-0"><div class="table-responsive"><table class="table table-sm table-hover mb-0">
                <thead><tr>@foreach($report->columns as $k => $c)<th @class(['text-end' => $report->isMoney($k)])>{{ $c[0] }}</th>@endforeach</tr></thead>
                <tbody>
                @forelse($report->rows as $row)
                    <tr @class(['fw-bold' => $row['style'], 'table-light' => $row['style'] === 'total'])>
                    @foreach($report->columns as $k => $c)
                        @php $text = $report->text($row, $k); @endphp
                        <td @class(['text-end' => $report->isMoney($k), 'text-nowrap' => $c[1] !== 'text', 'text-wrap' => $c[1] === 'text']) @if($loop->first && $row['level']) style="padding-left: {{ $row['level'] * 1.25 + 0.75 }}rem" @endif>@if($row['url'] && $text !== '' && ($k === 'document' || $k === 'party' || $k === 'account'))<a href="{{ $row['url'] }}">{{ $text }}</a>@else{{ $text }}@endif</td>
                    @endforeach
                    </tr>
                @empty <x-ts.empty :cols="count($report->columns)" text="Nothing to show for these dates." />
                @endforelse
                </tbody>
            </table></div></div>
        </div>
    @endif
</x-ts.page>
@endsection
