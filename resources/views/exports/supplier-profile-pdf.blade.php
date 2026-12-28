<!DOCTYPE html>
<html lang="en">
<head>
<title>Supplier Profile — {{ $supplier->name }}</title>
@include('exports.partials._pdf-head')
</head>
<body>

@include('exports.partials._pdf-company-header')

@include('exports.partials._pdf-company-footer')

<div class="doc-banner">
    <table>
        <tr>
            <td>
                <div class="db-title">Supplier Profile</div>
                <div class="db-sub">{{ $supplier->name }}</div>
            </td>
            <td class="db-right">
                @if($supplier->status)
                    <span style="background:#d4edda; color:#155724; padding:3px 8px; border-radius:3px; font-size:8pt; font-weight:bold;">Active</span>
                @else
                    <span style="background:#f8d7da; color:#721c24; padding:3px 8px; border-radius:3px; font-size:8pt; font-weight:bold;">Inactive</span>
                @endif
                <div class="db-date" style="margin-top:6px;">Since {{ $supplier->created_at->format('d M Y') }}</div>
            </td>
        </tr>
    </table>
</div>

@include('exports.partials._pdf-facts', ['wide' => ['Address', 'Remarks'], 'items' => [
    'City' => $supplier->city,
    'Country' => $supplier->country,
    'Status' => $supplier->status ? 'Active' : 'Inactive',
    'Registered' => $supplier->created_at->format('d M Y'),
    'Linked customers' => $supplier->customers->count(),
    'Total samples' => $supplier->samples->count(),
    'Address' => $supplier->address,
    'Remarks' => $supplier->remarks,
]])

@if($supplier->customers->count())
<div class="section-heading">Linked Customers</div>
        <table class="data-table data-table-fixed">
            <thead>
                <tr>
                    <th style="width:6%">#</th>
                    <th style="width:70%">Brand / Customer</th>
                    <th style="width:24%">Status</th>
                </tr>
            </thead>
            <tbody>
                @foreach($supplier->customers as $i => $c)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td class="fw-bold">{{ Illuminate\Support\Str::limit($c->display_name, 40) }}</td>
                    <td><span class="badge badge-{{ $c->status ? 'success' : 'danger' }}">{{ $c->status ? 'Active' : 'Inactive' }}</span></td>
                </tr>
                @endforeach
            </tbody>
        </table>
@endif

</body>
</html>
