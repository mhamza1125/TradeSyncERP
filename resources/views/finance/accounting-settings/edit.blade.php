@extends('index')
@section('title', 'Accounting settings - TradeSyncERP')
@section('content')
@php use App\Services\Accounting\AccountingSettings; @endphp
<x-ts.page title="Accounting settings" :crumbs="['Accounting', 'Settings']">
    <form method="POST" action="{{ route('accounting-settings.update') }}" data-once>
        @csrf @method('PUT')
        <div class="card"><div class="card-header"><h5 class="card-title">Rules</h5></div><div class="card-body"><div class="row">
            <x-ts.field name="require_second_approver" type="check" label="A second person must approve documents" :value="$settings->secondApproverRequired()" col="col-md-5" help="The person who entered or last changed a document can't approve it." />
            <x-ts.field name="year_start_month" type="select" label="Financial year starts in" :value="$settings->get('year_start_month')" :options="collect(range(1, 12))->mapWithKeys(fn ($m) => [$m => date('F', mktime(0, 0, 0, $m, 1))])" col="col-md-3" />
            <x-ts.field name="timezone" label="Time zone" :value="$settings->get('timezone')" col="col-md-4" help="Decides what &quot;today&quot; is for posting dates." />
        </div></div></div>
        <div class="card"><div class="card-header"><h5 class="card-title">Accounts used by automatic postings</h5></div><div class="card-body"><div class="row">
            @foreach(AccountingSettings::ACCOUNT_MAP as $purpose => $label)
                @php $now = $accounts->firstWhere('id', $chosen[$purpose]); @endphp
                <x-ts.field name="map[{{ $purpose }}]" type="select" :label="$label" :value="$chosen[$purpose]" col="col-md-6 col-xl-4"
                    :options="$accounts->where('type', $now?->type)->where('party_type', $now?->party_type)->mapWithKeys(fn ($a) => [$a->id => $a->label])" />
            @endforeach
        </div></div></div>
        <button class="btn btn-primary">Save settings</button>
    </form>
</x-ts.page>
@endsection
