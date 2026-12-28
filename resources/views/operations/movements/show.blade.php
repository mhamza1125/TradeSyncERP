@extends('index')

@section('title', 'Movement Detail - TradeSyncERP')

@section('content')
@php
    $movementTitle = 'Movement #'.$movement->id.' · '.$movement->issue_date->format('d M Y');
    $run = $movement->inspectionRun;
    $recipient = $movement->recipient_type && $movement->recipient_name
        ? $movement->recipient_name.' ('.$movement->recipient_type.')'
        : 'Not specified';
    $linkedRun = $run
        ? new \Illuminate\Support\HtmlString('<a href="'.e(route('inspections.show', $run->inspection)).'" class="fw-semibold">'.e($run->inspection->report_number ?? '—').'</a> <span class="text-muted">· Run #'.e($run->run_number ?? $run->id).'</span>')
        : null;
@endphp
<x-ts.page :title="$movementTitle" :status="$movement->status" :crumbs="['Sample Movements' => route('movements.index'), 'Movement #'.$movement->id]">
    <x-slot:actions>
        @can('sample-movements.edit')
        <a href="{{ route('movements.edit', $movement) }}" class="btn btn-primary"><i class="feather-edit-3 me-2"></i>Update return</a>
        @endcan
        @canany(['sample-movements.index', 'sample-movements.delete'])
        <div class="dropdown">
            <button class="btn btn-light-brand dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">More</button>
            <ul class="dropdown-menu dropdown-menu-end">
                @can('sample-movements.index')
                <li><a class="dropdown-item" href="{{ route('movements.export-pdf', $movement) }}" target="_blank"><i class="feather-download me-2"></i>Export PDF</a></li>
                @endcan
                @can('sample-movements.delete')
                <li><hr class="dropdown-divider"></li>
                <li><form action="{{ route('movements.destroy', $movement) }}" method="POST" onsubmit="return confirm('Delete this movement event and all its items?')">
                    @csrf @method('DELETE')
                    <button class="dropdown-item text-danger" type="submit"><i class="feather-trash-2 me-2"></i>Delete movement</button>
                </form></li>
                @endcan
            </ul>
        </div>
        @endcanany
    </x-slot:actions>

    <div class="card"><div class="card-body">
        <x-ts.facts :wide="['Remarks']" :items="[
            'Issue date' => $movement->issue_date->format('d M Y'),
            'Expected return' => $movement->expected_return_date?->format('d M Y'),
            'Actual return' => $movement->actual_return_date?->format('d M Y') ?? 'Not yet returned',
            'Alert days' => $movement->alert_days ? $movement->alert_days.' days' : null,
            'Recipient' => $recipient,
            'Assigned employees' => $movement->employees->pluck('employee_name')->implode(', ') ?: 'No employees assigned',
            'Order number' => $movement->order_number,
            'Inspection type' => $movement->inspectionType?->name,
            'Linked inspection run' => $linkedRun,
            'Remarks' => $movement->remarks,
        ]" />
    </div></div>

    <div class="card">
        <div class="card-header"><h5 class="card-title">Samples in this movement ({{ $movement->items->count() }})</h5></div>
        <div class="card-body p-0"><div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead><tr><th>Sample</th><th>Color</th><th>Size</th><th class="text-end" style="width:90px">Qty</th><th>Actual return</th><th>Status</th></tr></thead>
                <tbody>
                @forelse($movement->items as $item)
                    @php $itemStatus = $item->status ?? $movement->status; @endphp
                    <tr>
                        <td>
                            @if($item->sample)
                                <a href="{{ route('samples.show', $item->sample) }}" class="fw-semibold">{{ $item->sample->sample_code }}</a>
                                <div class="text-muted fs-11">{{ $item->sample->product_name }}</div>
                            @else
                                <span class="text-muted fst-italic">Removed</span>
                            @endif
                        </td>
                        <td>{{ optional($item->variation?->color)->name ?? '—' }}</td>
                        <td>{{ optional($item->variation?->size)->name ?? '—' }}</td>
                        <td class="text-end fw-semibold">{{ $item->quantity }}</td>
                        <td>
                            @if($item->actual_return_date)
                                {{ $item->actual_return_date->format('d M Y') }}
                            @elseif($movement->actual_return_date)
                                <span class="text-muted fst-italic">{{ $movement->actual_return_date->format('d M Y') }} (group)</span>
                            @else
                                <span class="text-muted">—</span>
                            @endif
                        </td>
                        <td><x-status-chip :status="$itemStatus" />{{ $item->status ? '' : ' *' }}</td>
                    </tr>
                @empty
                    <x-ts.empty :cols="6" text="No items found." />
                @endforelse
                </tbody>
            </table>
        </div></div>
        @if($movement->items->whereNull('status')->count())
        <div class="card-footer"><small class="text-muted">* Inheriting group status</small></div>
        @endif
    </div>

    @include('partials.attachment-panel', [
        'attachEntity'     => $movement,
        'attachEntityType' => 'movements',
        'attachLabel'      => 'Movement Attachments',
    ])
</x-ts.page>
@endsection
