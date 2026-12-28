@extends('index')
@section('title', 'Account - TradeSyncERP')
@section('content')
<x-ts.page :title="$account->exists ? 'Edit account' : 'Add account'" :crumbs="['Chart of accounts' => route('ledger-accounts.index'), $account->exists ? $account->label : 'New']">
    <form method="POST" action="{{ $account->exists ? route('ledger-accounts.update', $account) : route('ledger-accounts.store') }}" class="card" data-once>
        @csrf @if($account->exists) @method('PUT') @endif
        <div class="card-body"><div class="row">
            @if(! $account->exists || $account->parent_id)
            <x-ts.field name="parent_id" label="Under group" type="select" :options="$groups" empty="— Choose a group —" :value="$account->parent_id" required col="col-md-6 col-lg-4" help="The account gets the type of its group." />
            @endif
            <x-ts.field name="code" label="Code" :value="$account->code" col="col-4 col-md-2" :required="$account->exists" :help="$account->exists ? null : 'Leave blank for the next free code.'" />
            <x-ts.field name="name" label="Name" :value="$account->name" required col="col-8 col-md-4 col-lg-3" />
            <x-ts.field name="description" label="Description" :value="$account->description" col="col-md-6 col-lg-3" />
            <x-ts.field name="is_group" label="Group (only gives a subtotal)" type="check" :value="$account->is_group" col="col-6 col-md-3" />
            <x-ts.field name="is_active" label="Active" type="check" :value="$account->is_active" col="col-6 col-md-3" />
        </div></div>
        <div class="card-footer d-flex gap-2">
            <button class="btn btn-primary" type="submit">Save</button>
            <a href="{{ route('ledger-accounts.index') }}" class="btn btn-light-brand">Cancel</a>
        </div>
    </form>
    @if($account->exists && auth()->user()->can('ledger-accounts.delete'))
    <form method="POST" action="{{ route('ledger-accounts.destroy', $account) }}" data-confirm="Delete this account? Only an unused account can be deleted." data-once>
        @csrf @method('DELETE')
        <button class="btn btn-outline-danger btn-sm" type="submit">Delete account</button>
    </form>
    @endif
</x-ts.page>
@endsection
