@extends('index')
@section('title', 'Close '.$period->name.' - TradeSyncERP')
@section('content')
@php $ready = collect($checks)->every(fn ($c) => $c['ok'] || ! $c['blocks']); @endphp
<x-ts.page :title="'Close '.$period->name" :crumbs="['Financial years' => route('fiscal-years.index'), 'Close '.$period->name]">
    <div class="card"><div class="card-header"><h5 class="card-title">Checklist</h5></div><div class="card-body p-0"><div class="table-responsive"><table class="table mb-0"><tbody>
        @foreach($checks as $check)
        <tr><td style="width:130px"><span class="ts-chip ts-chip-{{ $check['ok'] ? 'pass' : ($check['blocks'] ? 'fail' : 'conditional') }}">{{ $check['ok'] ? 'Done' : ($check['blocks'] ? 'Not done' : 'Look at this') }}</span></td>
            <td class="text-wrap">{{ $check['label'] }}@if($check['details'])<div class="text-muted">{{ implode(', ', $check['details']) }}</div>@endif</td></tr>
        @endforeach
    </tbody></table></div></div></div>
    <form method="POST" action="{{ route('fiscal-periods.lock', $period) }}" data-once>
        @csrf
        @if($cash->isNotEmpty())
        <div class="card"><div class="card-header"><h5 class="card-title">Cash count on {{ $period->end_date->format('d M Y') }}</h5></div><div class="card-body p-0"><div class="table-responsive"><table class="table mb-0">
            <thead><tr><th>Cash account</th><th class="text-end">Books</th><th class="text-end" style="min-width:150px">Counted</th><th style="min-width:220px">Reason for a difference</th></tr></thead>
            <tbody>
            @foreach($cash as $row)
                <tr><td>{{ $row->account->account_name }}</td><td class="text-end">{{ $row->account->currency }} @money($row->book)</td>
                    <td><input type="number" step="0.01" min="0" name="counts[{{ $row->account->id }}]" value="{{ old('counts.'.$row->account->id) }}" class="form-control text-end" required aria-label="Counted cash of {{ $row->account->account_name }}"></td>
                    <td><input name="notes[{{ $row->account->id }}]" value="{{ old('notes.'.$row->account->id) }}" maxlength="500" class="form-control" aria-label="Reason for a difference"></td></tr>
            @endforeach
            </tbody>
        </table></div></div></div>
        @endif
        <div class="d-flex gap-2"><button class="btn btn-primary" @disabled(! $ready)>Lock {{ $period->name }}</button><a class="btn btn-light-brand" href="{{ route('fiscal-years.index') }}">Back</a></div>
        <p class="text-muted fs-12 mt-2">Once it is locked, nothing can be posted into this month until someone with permission reopens it.</p>
    </form>
</x-ts.page>
@endsection
