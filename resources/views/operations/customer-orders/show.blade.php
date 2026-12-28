@extends('index')

@section('title', $customerOrder->order_code . ' - TradeSyncERP')

@section('content')
{{-- Record page standard: title + status in the header, Edit and a "More" menu as actions,
     the facts in one tight grid, then one card per section (docs/DESIGN.md). --}}
<x-ts.page :title="$customerOrder->order_code" :status="$customerOrder->status" :crumbs="['Customer Orders' => route('customer-orders.index'), $customerOrder->order_code]">
    <x-slot:actions>
        @can('customer-orders.edit')
        <a href="{{ route('customer-orders.edit', $customerOrder) }}" class="btn btn-primary"><i class="feather-edit-3 me-2"></i>Edit</a>
        @endcan
        <div class="dropdown">
            <button class="btn btn-light-brand dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">More</button>
            <ul class="dropdown-menu dropdown-menu-end">
                <li><a class="dropdown-item" href="{{ route('customer-orders.export-pdf', $customerOrder) }}" target="_blank"><i class="feather-download me-2"></i>Export PDF</a></li>
                @can('customer-orders.delete')
                <li><hr class="dropdown-divider"></li>
                <li><form action="{{ route('customer-orders.destroy', $customerOrder) }}" method="POST" onsubmit="return confirm('Delete this order?')">
                    @csrf @method('DELETE')
                    <button class="dropdown-item text-danger" type="submit"><i class="feather-trash-2 me-2"></i>Delete order</button>
                </form></li>
                @endcan
            </ul>
        </div>
    </x-slot:actions>

    <div class="card"><div class="card-body">
        <x-ts.facts :wide="['Remarks']" :items="[
            'Order number' => $customerOrder->order_number,
            'Brand' => $customerOrder->customer?->display_name,
            'Supplier' => $customerOrder->supplier?->name,
            'Order date' => $customerOrder->order_date->format('d M Y'),
            'ETD' => $customerOrder->required_by?->format('d M Y'),
            'Items' => $customerOrder->items->count().' · '.number_format($customerOrder->items->sum('quantity')).' pcs',
            'Remarks' => $customerOrder->remarks,
        ]" />
    </div></div>

    <div class="card">
        <div class="card-header"><h5 class="card-title">Requested items</h5></div>
        <div class="card-body p-0"><div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead><tr><th style="width:48px">#</th><th>Product category</th><th class="text-end" style="width:120px">Qty</th><th>Description</th></tr></thead>
                <tbody>
                @forelse($customerOrder->items as $i => $item)
                    <tr>
                        <td class="text-muted">{{ $i + 1 }}</td>
                        <td class="fw-semibold">{{ $item->productCategory->category_name ?? '—' }}</td>
                        <td class="text-end">{{ number_format($item->quantity) }}</td>
                        <td class="text-muted">{{ $item->description ?: '—' }}</td>
                    </tr>
                @empty
                    <x-ts.empty :cols="4" text="No items." />
                @endforelse
                </tbody>
            </table>
        </div></div>
    </div>

    @include('partials.attachment-panel', [
        'attachEntity'     => $customerOrder,
        'attachEntityType' => 'customer-orders',
        'attachLabel'      => 'Attachments',
    ])
</x-ts.page>
@endsection
