@extends('index')
@section('title', 'Financial years - TradeSyncERP')
@section('content')
<x-ts.page title="Financial years and periods" :crumbs="['Accounting', 'Financial years']">
    <x-slot:actions>
        @can('fiscal-periods.lock')
        <form method="POST" action="{{ route('fiscal-years.store') }}" class="d-flex gap-2" data-once>
            @csrf
            <input type="date" name="date" class="form-control" value="{{ $years->isNotEmpty() ? $years->first()->end_date->addDay()->toDateString() : $today }}" aria-label="Any date in the new financial year" required>
            <button class="btn btn-primary text-nowrap">Add year</button>
        </form>
        @endcan
    </x-slot:actions>
    @forelse($years as $year)
    <div class="card">
        <div class="card-header"><h5 class="card-title">{{ $year->name }} <span class="text-muted fs-12">{{ $year->start_date->format('d M Y') }} – {{ $year->end_date->format('d M Y') }}</span></h5>
            <div class="d-flex gap-2 align-items-center"><x-status-chip :status="$year->status" />@includeIf('finance.fiscal-years._year-actions')</div></div>
        <div class="card-body p-0"><div class="table-responsive"><table class="table mb-0">
            <thead><tr><th>Month</th><th>Status</th><th>Locked by</th><th class="text-end">Actions</th></tr></thead>
            <tbody>
            @foreach($year->periods as $period)
                <tr>
                    <td>{{ $period->name }}</td>
                    <td><x-status-chip :status="$period->status" /> @if($period->reopen_reason)<span class="text-muted fs-12">Reopened: {{ $period->reopen_reason }}</span>@endif</td>
                    <td>{{ $period->isLocked() ? ($period->lockedBy?->name ?? '—').', '.$period->locked_at?->format('d M Y H:i') : '—' }}</td>
                    <td class="text-end">
                        @if($period->isLocked())
                            @if(! $year->isClosed() && auth()->user()->can('fiscal-periods.reopen'))
                            <button type="button" class="btn btn-sm btn-outline-danger" data-reason-action="{{ route('fiscal-periods.reopen', $period) }}" data-reason-title="Reopen {{ $period->name }}" data-reason-help="Entries can then be posted into this month again. The reason is kept and logged.">Reopen</button>
                            @endif
                        @elseif($period->start_date->toDateString() <= $today && auth()->user()->can('fiscal-periods.lock'))
                            @includeFirst(['finance.fiscal-years._close-link', 'finance.fiscal-years._lock-button'])
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table></div></div>
    </div>
    @empty <div class="card"><div class="card-body text-muted">No financial year yet. Add one with the button above.</div></div>
    @endforelse
    {{ $years->links() }}
</x-ts.page>
@endsection
