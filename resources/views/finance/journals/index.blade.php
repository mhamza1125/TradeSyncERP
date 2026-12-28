@extends('index')
@section('title', 'Journals - TradeSyncERP')
@section('content')
<x-ts.page title="Journals" :crumbs="['Accounting', 'Journals']">
    <x-slot:filters>
    <form method="GET" class="card"><div class="card-body pb-0"><div class="row">
        <x-ts.field name="search" :value="request('search')" placeholder="Number, reference or text" col="col-md-4" aria-label="Search" />
        <x-ts.field name="type" type="select" :options="$types" empty="All types" :value="request('type')" col="col-md-2" aria-label="Type" />
        <x-ts.field name="from_date" type="date" :value="request('from_date')" col="col-md-2" aria-label="From" />
        <x-ts.field name="to_date" type="date" :value="request('to_date')" col="col-md-2" aria-label="To" />
        <div class="col-md-2 mb-3"><button class="btn btn-primary w-100">Filter</button></div>
    </div></div></form>
    </x-slot:filters>
    <div class="card"><div class="card-body p-0"><div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead><tr><th>Date</th><th>Number</th><th>Type</th><th>Reference</th><th>Description</th><th class="text-end">Amount (PKR)</th></tr></thead>
            <tbody>
            @forelse($entries as $entry)
                <tr>
                    <td class="text-nowrap">{{ $entry->entry_date->format('d M Y') }}</td>
                    <td class="text-nowrap">@if($hidden->has($entry->id)){{ $entry->number }}@else<a href="{{ route('journals.show', $entry) }}">{{ $entry->number }}</a>@endif</td>
                    <td>{{ $entry->type }} @if($entry->reversedBy)<x-status-chip status="Reversed" /> @endif</td>
                    <td class="text-nowrap">{{ $entry->reference ?? '—' }}</td>
                    @if($hidden->has($entry->id))<td class="text-muted">{{ \App\Services\Accounting\SalaryPrivacy::TEXT }}</td><td class="text-end text-muted">Hidden</td>
                    @else<td>{{ Str::limit($entry->narration, 90) }}</td><td class="text-end">@money($entry->lines_sum_debit)</td>@endif
                </tr>
            @empty <x-ts.empty :cols="6" text="No journals yet." />
            @endforelse
            </tbody>
        </table>
    </div></div>@if($entries->hasPages())<div class="card-footer">{{ $entries->links() }}</div>@endif</div>
</x-ts.page>
@endsection
