@extends('index')

@section('title', 'Customer: ' . $customer->display_name . ' - TradeSyncERP')

@section('content')
<x-ts.page :title="$customer->display_name" :status="$customer->status ? 'Active' : 'Inactive'" :crumbs="['Customers' => route('masters.customers.index'), $customer->display_name]">
    <x-slot:actions>
        @can('customers.edit')
        <a href="{{ route('masters.customers.edit', $customer) }}" class="btn btn-primary"><i class="feather-edit-3 me-2"></i>Edit</a>
        @endcan
        <div class="dropdown">
            <button class="btn btn-light-brand dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">More</button>
            <ul class="dropdown-menu dropdown-menu-end">
                @can('finance-reports.index')
                <li><a class="dropdown-item" href="{{ route('reports.customer-ledger', ['party' => $customer->id]) }}"><i class="feather-book-open me-2"></i>Customer ledger</a></li>
                @endcan
                <li><a class="dropdown-item" href="{{ route('masters.customers.export-single-pdf', $customer) }}" target="_blank"><i class="feather-download me-2"></i>Export PDF</a></li>
                @can('customers.delete')
                <li><hr class="dropdown-divider"></li>
                <li><form action="{{ route('masters.customers.destroy', $customer) }}" method="POST" onsubmit="return confirm('Delete this customer?')">
                    @csrf @method('DELETE')
                    <button class="dropdown-item text-danger" type="submit"><i class="feather-trash-2 me-2"></i>Delete customer</button>
                </form></li>
                @endcan
            </ul>
        </div>
    </x-slot:actions>

    <div class="card"><div class="card-body">
        <x-ts.facts :wide="['Address']" :items="[
            'Brand' => $customer->display_name,
            'Customer name' => $customer->customer_name,
            'Contact person' => $customer->contact_person,
            'Currency' => $customer->currency?->currency_code,
            'Created' => $customer->created_at->format('d M Y, h:i A'),
            'Address' => $customer->address,
        ]" />
    </div></div>

    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-header"><h5 class="card-title">Activity</h5></div>
                <div class="card-body">
                    @php $activities = $customer->activities ?? collect(); @endphp
                    @forelse($activities as $activity)
                        <div @class(['mb-3' => ! $loop->last])>
                            <div class="fw-semibold">{{ $activity->description }}</div>
                            <small class="text-muted">by {{ optional($activity->causer)->name ?? 'System' }} — {{ $activity->created_at->diffForHumans() }}</small>
                        </div>
                    @empty
                        <p class="text-muted mb-0">No activity recorded yet.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    @include('partials.attachment-panel', [
        'attachEntity'     => $customer,
        'attachEntityType' => 'customers',
        'attachLabel'      => 'Customer Attachments',
    ])
</x-ts.page>
@endsection
