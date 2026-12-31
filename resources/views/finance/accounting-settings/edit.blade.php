@extends('index')
@section('title', 'Accounting settings - TradeSyncERP')
@section('content')
@php use App\Services\Accounting\AccountingSettings; @endphp
<x-ts.page title="Accounting settings" :crumbs="['Accounting', 'Settings']">
    <form method="POST" action="{{ route('accounting-settings.update') }}" data-once>
        @csrf @method('PUT')
        <div class="card"><div class="card-header"><h5 class="card-title">Rules</h5></div><div class="card-body"><div class="row">
            <x-ts.field name="year_start_month" type="select" label="Financial year starts in" :value="$settings->get('year_start_month')" :options="collect(range(1, 12))->mapWithKeys(fn ($m) => [$m => date('F', mktime(0, 0, 0, $m, 1))])" col="col-md-4" />
            <x-ts.field name="timezone" label="Time zone" :value="$settings->get('timezone')" col="col-md-4" help="Decides which day is today for posting dates." />
        </div></div></div>
        <div class="card">
            <div class="card-header"><h5 class="card-title">Approvals</h5><span class="text-muted fs-12">Ticked: a second person must approve it. Not ticked: whoever enters it can approve and post it themselves.</span></div>
            <div class="card-body"><div class="row">
                @foreach(AccountingSettings::APPROVALS as $kind => $label)
                <x-ts.field name="approval[{{ $kind }}]" type="check" :label="$label" :value="$settings->secondApproverRequired($kind)" col="col-md-6 col-xl-4" />
                @endforeach
            </div></div>
        </div>
        @role('Admin')
        <div class="card border-danger"><div class="card-header"><h5 class="card-title">Testing phase</h5>@if($cleanupUntil)<span class="text-danger fs-12">On until {{ date('d M Y', strtotime($cleanupUntil)) }}</span>@endif</div><div class="card-body">
            <x-ts.field name="voucher_cleanup" type="check" label="Administrators can delete vouchers, posted ones too" :value="$cleanupUntil !== null" col="" help="For cleaning up test entries. It switches itself off after 30 days. Switch it off before real work starts: real mistakes are corrected with a reversal." />
        </div></div>
        @endrole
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
