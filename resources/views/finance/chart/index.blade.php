@extends('index')
@section('title', 'Chart of accounts - TradeSyncERP')
@section('content')
<x-ts.page title="Chart of accounts" :crumbs="['Accounting', 'Chart of accounts']">
    <x-slot:actions>
        @can('ledger-accounts.create')<a href="{{ route('ledger-accounts.create') }}" class="btn btn-primary"><i class="feather-plus me-2"></i>Add account</a>@endcan
    </x-slot:actions>
    <div class="card"><div class="card-body p-0"><div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead><tr><th>Code</th><th>Account</th><th>Type</th><th>Kept per</th><th class="text-end">Balance (PKR)</th><th class="text-end">Actions</th></tr></thead>
            <tbody>
            @forelse($rows as ['account' => $a, 'depth' => $depth, 'balance' => $balance])
                <tr @class(['text-muted' => ! $a->is_active])>
                    <td>{{ $a->code }}</td>
                    <td style="padding-left: {{ 12 + $depth * 22 }}px" @class(['fw-bold' => $a->is_group])>{{ $a->name }}
                        @unless($a->is_active)<x-status-chip status="Inactive" /> @endunless</td>
                    <td>{{ $a->type }}</td>
                    <td>{{ $a->party_type ? ucfirst($a->party_type) : ($a->cashBankAccount ? $a->cashBankAccount->account_type.' account' : '—') }}</td>
                    <td @class(['text-end', 'fw-bold' => $a->is_group])>{{ \App\Services\Accounting\Money::drCr($balance) }}</td>
                    <td><div class="hstack gap-2 justify-content-end">
                        @if(! $a->is_group && Route::has('reports.general-ledger') && auth()->user()->can('finance-reports.index'))
                        <a href="{{ route('reports.general-ledger', ['ledger_account_id' => $a->id]) }}" class="avatar-text avatar-md" title="Ledger" aria-label="Ledger of {{ $a->name }}"><i class="feather-book-open"></i></a>
                        @endif
                        @can('ledger-accounts.edit')
                        <a href="{{ route('ledger-accounts.edit', $a) }}" class="avatar-text avatar-md" title="Edit" aria-label="Edit {{ $a->name }}"><i class="feather-edit-2"></i></a>
                        @endcan
                    </div></td>
                </tr>
            @empty
                <x-ts.empty :cols="6" text="The chart of accounts is empty. Run: php artisan db:seed --class=ChartOfAccountsSeeder" />
            @endforelse
            </tbody>
        </table>
    </div></div></div>
    <p class="text-muted fs-12">Bold lines are groups: they show the total of the accounts under them and accept no entries. Dr = debit balance, Cr = credit balance.</p>
</x-ts.page>
@endsection
