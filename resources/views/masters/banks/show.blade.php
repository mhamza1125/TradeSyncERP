@extends('index')

@section('title', 'Bank: ' . $bank->bank_name . ' - TradeSyncERP')

@section('content')
<x-ts.page :title="$bank->bank_name" :status="$bank->status ? 'Active' : 'Inactive'" :crumbs="['Banks' => route('masters.banks.index'), $bank->bank_name]">
    @can('banks.edit')
    <x-slot:actions>
        <a href="{{ route('masters.banks.edit', $bank) }}" class="btn btn-primary"><i class="feather-edit-3 me-2"></i>Edit</a>
    </x-slot:actions>
    @endcan

    <div class="card"><div class="card-body">
        <x-ts.facts :items="[
            'Bank name' => $bank->bank_name,
            'Account title' => $bank->account_title,
            'Branch' => $bank->branch_name,
            'Account number' => $bank->account_number,
            'IBAN' => $bank->iban,
            'SWIFT / BIC code' => $bank->swift_code,
        ]" />
    </div></div>

    <div class="card">
        <div class="card-header"><h5 class="card-title">Linked accounts</h5></div>
        <div class="card-body p-0"><div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead><tr><th>Account name</th><th>Type</th><th>Currency</th><th>Status</th></tr></thead>
                <tbody>
                @forelse($bank->accounts as $acct)
                    <tr>
                        <td class="fw-semibold text-dark">{{ $acct->account_name }}</td>
                        <td>{{ $acct->account_type }}</td>
                        <td>{{ $acct->currency ?? '—' }}</td>
                        <td><x-status-chip :status="$acct->status ? 'Active' : 'Inactive'" /></td>
                    </tr>
                @empty
                    <x-ts.empty :cols="4" text="No accounts linked." />
                @endforelse
                </tbody>
            </table>
        </div></div>
    </div>
</x-ts.page>
@endsection
