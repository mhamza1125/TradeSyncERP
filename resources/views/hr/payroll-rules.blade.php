@extends('index')
@section('title', 'Payroll rules - TradeSyncERP')
@section('content')
@php
    $company = $scope === 'company';
    $name = $company ? 'The whole company' : ($target->name ?? $target->employee_name);
    $rulesClass = \App\Services\Hr\PayrollRules::class;
@endphp
<x-ts.page title="Payroll rules" :crumbs="['HR', 'HR setup', 'Payroll rules']">
    <p class="text-muted">Rules are set for the whole company. A department can have its own, and an employee can have their own. The most specific one applies.</p>
    <form method="GET" class="card"><div class="card-body pb-0"><div class="row">
        <x-ts.field name="scope" label="Rules of" type="select" :options="['company' => 'The whole company', 'department' => 'A department', 'employee' => 'An employee']" :value="$scope" data-native onchange="this.form.querySelectorAll('[data-for]').forEach(d => { d.hidden = d.dataset.for !== this.value; d.querySelector('select').disabled = d.hidden; })" />
        @foreach(['department' => $departments, 'employee' => $employees] as $kind => $options)
        <div class="col-md-4 mb-3" data-for="{{ $kind }}" @if($scope !== $kind) hidden @endif><label class="form-label" for="s_{{ $kind }}">{{ ucfirst($kind) }}</label>
            <select name="scope_id" id="s_{{ $kind }}" class="form-select" data-native @disabled($scope !== $kind)>@foreach($options as $id => $text)<option value="{{ $id }}" @selected($scope === $kind && $target->id === $id)>{{ $text }}{{ ($overrides[$kind] ?? collect())->contains($id) ? ' (has own rules)' : '' }}</option>@endforeach</select></div>
        @endforeach
        <div class="col-md-2 mb-3 d-flex align-items-end"><button class="btn btn-light-brand w-100">Open</button></div>
    </div></div></form>
    <form method="POST" action="{{ route('payroll-rules.update') }}" class="card" data-once>
        @csrf @method('PUT')
        <input type="hidden" name="scope" value="{{ $scope }}"><input type="hidden" name="scope_id" value="{{ $target?->id }}">
        <div class="card-header"><h5 class="card-title">{{ $name }}</h5></div>
        <div class="card-body pb-0"><div class="row">
        @foreach($rulesClass::RULES as $rule => [$label, $default, $spec, $help])
            @php
                $value = $own[$rule] ?? '';
                $above = 'As above: '.$rulesClass::text($rule, $inherited[$rule]);
                $empty = $company ? null : $above;
            @endphp
            @if($spec === 'shift')
                <x-ts.field name="rules[{{ $rule }}]" :label="$label" type="select" :options="$shifts" :empty="$company ? 'None: lateness is not counted' : $above" :value="$value" :help="$help" data-native />
            @elseif($spec === 'days')
                @php $chosen = old('rules.weekly_off', $value === '' ? [] : explode(',', $value)); @endphp
                <div class="col-md-8 mb-3"><span class="form-label d-block">{{ $label }}</span>
                    <div class="d-flex flex-wrap gap-3">
                    @foreach([...$rulesClass::DAYS, 'none' => 'None'] as $d => $day)
                        <div class="form-check"><input class="form-check-input" type="checkbox" name="rules[weekly_off][]" value="{{ $d }}" id="off{{ $d }}" @checked(in_array((string) $d, array_map('strval', (array) $chosen), true))><label class="form-check-label" for="off{{ $d }}">{{ $day }}</label></div>
                    @endforeach
                    </div>
                    @if(! $company)<small class="text-muted">{{ $above }} (leave all empty to keep it)</small>@endif
                    @error('rules.weekly_off')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
            @elseif(is_string(array_key_first($spec)))
                <x-ts.field name="rules[{{ $rule }}]" :label="$label" type="select" :options="$spec" :empty="$empty" :required="$company" :value="$value" :help="$help" data-native />
            @else
                <x-ts.field name="rules[{{ $rule }}]" :label="$label" type="number" step="any" min="0" :required="$company" :value="$value" :placeholder="$empty" :help="$help" />
            @endif
        @endforeach
        @if($company)
            <x-ts.field name="leave_year_start_month" label="Leave year starts in" type="select" :options="collect(range(1, 12))->mapWithKeys(fn ($m) => [$m => date('F', mktime(0, 0, 0, $m, 1))])" :value="$leaveYearStart" required data-native />
        @endif
        </div></div>
        <div class="card-footer"><button class="btn btn-primary">Save rules</button></div>
    </form>
</x-ts.page>
@endsection
