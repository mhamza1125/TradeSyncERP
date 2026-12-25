@extends('index')

@section('title', 'Purchase Orders - TradeSyncERP')

@section('content')
<div class="nxl-content">
    <div class="page-header">
        <div class="page-header-left d-flex align-items-center">
            <div class="page-header-title"><h5 class="m-b-10">Purchase Orders</h5></div>
            <ul class="breadcrumb">
                <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Home</a></li>
                <li class="breadcrumb-item">Purchase Orders</li>
            </ul>
        </div>
        <div class="page-header-right ms-auto">
            <div class="page-header-right-items">
                <div class="d-flex d-md-none">
                    <a href="javascript:void(0)" class="page-header-right-close-toggle">
                        <i class="feather-arrow-left me-2"></i><span>Back</span>
                    </a>
                </div>
                <div class="d-flex align-items-center gap-2 page-header-right-items-wrapper">
                    <a href="javascript:void(0);" class="btn btn-icon btn-light-brand" data-bs-toggle="collapse" data-bs-target="#collapseFilters">
                        <i class="feather-filter"></i>
                    </a>
                    @can('purchase-orders.index')
                    <a href="{{ route('purchase-orders.export-list-pdf', request()->query()) }}" class="btn btn-light-brand" target="_blank">
                        <i class="feather-download me-2"></i><span>Export PDF</span>
                    </a>
                    @endcan
                    @can('purchase-orders.create')
                    <a href="{{ route('purchase-orders.create') }}" class="btn btn-primary">
                        <i class="feather-plus me-2"></i><span>Add Purchase Order</span>
                    </a>
                    @endcan
                </div>
            </div>
            <div class="d-md-none d-flex align-items-center">
                <a href="javascript:void(0)" class="page-header-right-open-toggle">
                    <i class="feather-align-right fs-20"></i>
                </a>
            </div>
        </div>
    </div>

    <div id="collapseFilters" class="accordion-collapse collapse page-header-collapse">
        <div class="accordion-body pb-2">
            <form method="GET" action="{{ route('purchase-orders.index') }}">
                <div class="row g-3">
                    <div class="col-md-4">
                        <input type="text" name="search" class="form-control" placeholder="Search PO number..." value="{{ request('search') }}">
                    </div>
                    <div class="col-md-3">
                        <select name="supplier_id" class="form-select"><option value="">All suppliers</option>@foreach($suppliers as $id => $name)<option value="{{ $id }}" @selected(request('supplier_id') == $id)>{{ $name }}</option>@endforeach</select>
                    </div>
                    <div class="col-md-2">
                        <input type="date" name="from_date" class="form-control" value="{{ request('from_date') }}">
                    </div>
                    <div class="col-md-1">
                        <button type="submit" class="btn btn-primary w-100"><i class="feather-search"></i></button>
                    </div>
                    <div class="col-md-1">
                        <a href="{{ route('purchase-orders.index') }}" class="btn btn-light-brand w-100">Reset</a>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="main-content">
        @include('partials.flash-messages')

        <div class="row">
            <div class="col-lg-12">
                <div class="card stretch stretch-full">
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover" id="purchaseOrderList">
                                <thead>
                                    <tr>
                                        <th>PO Number</th>
                                        <th>Supplier</th>
                                        <th>Date</th>
                                        <th class="text-end">Total</th>
                                        <th class="text-end">Billed</th>
                                        <th>Status</th>
                                        <th class="text-end">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($purchaseOrders as $po)
                                    @php $poBilled = \App\Services\Accounting\Money::add((string) ($po->live_bills_sum_total_amount ?? 0), (string) ($po->expenses_sum_amount ?? 0)); @endphp
                                    <tr class="single-item">
                                        <td class="fw-semibold text-dark">{{ $po->po_number }}</td>
                                        <td>{{ $po->supplier?->name ?? '—' }}</td>
                                        <td>{{ $po->po_date->format('d M Y') }}</td>
                                        <td class="text-end">@money($po->total_amount)</td>
                                        <td class="text-end">@money($poBilled)</td>
                                        <td><x-status-chip :status="\App\Models\PurchaseOrder::billingStatus($po->total_amount, $poBilled)" /></td>
                                        <td>
                                            <div class="hstack gap-2 justify-content-end">
                                                @can('purchase-orders.index')
                                                <a href="{{ route('purchase-orders.show', $po) }}" class="avatar-text avatar-md" data-bs-toggle="tooltip" title="View">
                                                    <i class="feather feather-eye"></i>
                                                </a>
                                                @endcan
                                                @can('purchase-orders.edit')
                                                <a class="avatar-text avatar-md" href="{{ route('purchase-orders.edit', $po) }}" data-bs-toggle="tooltip" title="Edit" aria-label="Edit">
                                                    <i class="feather feather-edit-3" aria-hidden="true"></i>
                                                </a>
                                                @endcan
                                                @can('purchase-orders.delete')
                                                @if(bccomp($poBilled, '0', 2) === 0)
                                                <form class="d-inline-flex" action="{{ route('purchase-orders.destroy', $po) }}" method="POST"
                                                      onsubmit="return confirm('Delete this purchase order?')">
                                                    @csrf @method('DELETE')
                                                    <button class="avatar-text avatar-md p-0 text-danger" type="submit" data-bs-toggle="tooltip" title="Delete" aria-label="Delete">
                                                        <i class="feather feather-trash-2" aria-hidden="true"></i>
                                                    </button>
                                                </form>
                                                @endif
                                                @endcan
                                            </div>
                                        </td>
                                    </tr>
                                    @empty
                                    <tr>
                                        <td colspan="7" class="text-center py-5 text-muted">
                                            <i class="feather-shopping-cart fs-1 d-block mb-2"></i>
                                            No purchase orders found.
                                        </td>
                                    </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                    @if($purchaseOrders->hasPages())
                    <div class="card-footer d-flex justify-content-between align-items-center">
                        <small class="text-muted">Showing {{ $purchaseOrders->firstItem() }}–{{ $purchaseOrders->lastItem() }} of {{ $purchaseOrders->total() }}</small>
                        {{ $purchaseOrders->links() }}
                    </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
