@extends('index')

@section('title', $supplier->name . ' - TradeSyncERP')

@section('content')
<x-ts.page :title="$supplier->name" :status="$supplier->status ? 'Active' : 'Inactive'" :crumbs="['Suppliers' => route('masters.suppliers.index'), $supplier->name]">
    <x-slot:actions>
        @can('suppliers.edit')
        <a href="{{ route('masters.suppliers.edit', $supplier) }}" class="btn btn-primary"><i class="feather-edit-3 me-2"></i>Edit</a>
        @endcan
        <div class="dropdown">
            <button class="btn btn-light-brand dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">More</button>
            <ul class="dropdown-menu dropdown-menu-end">
                <li><a class="dropdown-item" href="{{ route('masters.suppliers.export-single-pdf', $supplier) }}" target="_blank"><i class="feather-download me-2"></i>Export PDF</a></li>
            </ul>
        </div>
    </x-slot:actions>

    @php
        $linkedCustomers = $supplier->customers->map(fn ($c) => $c->display_name.($c->customer_name && $c->customer_name !== $c->display_name ? ' ('.$c->customer_name.')' : ''))->implode(', ');
    @endphp
    <div class="card"><div class="card-body">
        <x-ts.facts :wide="['Address', 'Remarks', 'Linked customers']" :items="[
            'Name' => $supplier->name,
            'City' => $supplier->city,
            'Country' => $supplier->country,
            'Linked customers' => $linkedCustomers,
            'Address' => $supplier->address,
            'Remarks' => $supplier->remarks,
        ]" />
    </div></div>

    <div class="card">
        <div class="card-header"><h5 class="card-title">Samples ({{ $supplier->samples->count() }})</h5></div>
        <div class="card-body p-0"><div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead><tr><th>Sample code</th><th>Product</th><th>Customer</th><th>Status</th></tr></thead>
                <tbody>
                @forelse($supplier->samples as $sample)
                    <tr>
                        <td><a href="{{ route('samples.show', $sample) }}" class="fw-semibold">{{ $sample->sample_code }}</a></td>
                        <td>{{ $sample->product_name }}</td>
                        <td>{{ $sample->customer?->display_name ?? '—' }}</td>
                        <td><x-status-chip :status="$sample->status" /></td>
                    </tr>
                @empty
                    <x-ts.empty :cols="4" text="No samples linked yet." />
                @endforelse
                </tbody>
            </table>
        </div></div>
    </div>

    @include('partials.attachment-panel', [
        'attachEntity'     => $supplier,
        'attachEntityType' => 'suppliers',
        'attachLabel'      => 'Supplier Attachments',
    ])
</x-ts.page>
@endsection
