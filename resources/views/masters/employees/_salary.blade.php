{{-- Salary section of the employee page (needs salary-figures.view). id="salary" is the anchor
     EmployeeSalaryController redirects to after saving or removing a salary. --}}
<div id="salary">
    <div class="card">
        <div class="card-header"><h5 class="card-title">Salary history</h5></div>
        <div class="card-body p-0"><div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead><tr><th>From</th><th class="text-end">Basic</th><th>Allowances</th><th>Note</th><th></th></tr></thead>
                <tbody>
                @forelse($salaries as $salary)
                    <tr><td class="text-nowrap">{{ $salary->effective_from->format('d M Y') }}</td><td class="text-end">@money($salary->basic)</td>
                        <td class="text-wrap">@forelse($salary->allowances as $a){{ $a->type->name }}: {{ $a->kind === 'percent' ? (float) $a->value.'% of basic' : number_format($a->value, 2) }}@if(! $loop->last), @endif @empty — @endforelse</td>
                        <td class="text-wrap">{{ $salary->note ?? '—' }}</td>
                        <td class="text-end">@can('salary-figures.edit')<form method="POST" action="{{ route('employee-salaries.destroy', [$employee, $salary]) }}" data-once data-confirm="Remove the salary from {{ $salary->effective_from->format('d M Y') }}?">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">Remove</button></form>@endcan</td></tr>
                @empty
                    <x-ts.empty :cols="5" text="No salary yet. Payroll can't include this employee until one is entered." />
                @endforelse
                </tbody>
            </table>
        </div></div>
    </div>

    @can('salary-figures.edit')
    <div class="card">
        <div class="card-header"><h5 class="card-title">New salary</h5></div>
        <div class="card-body">
            <form method="POST" action="{{ route('employee-salaries.store', $employee) }}" data-once>
                @csrf
                <div class="row">
                    <x-ts.field name="effective_from" label="Starts on" type="date" required :value="$salaries->isEmpty() ? $employee->joining_date : null" help="The 1st of a month, or the joining date." />
                    <x-ts.field name="basic" label="Basic salary per month (PKR)" type="money" required />
                    <x-ts.field name="note" label="Note" maxlength="500" placeholder="e.g. Yearly increase" />
                </div>
                @php $rows = old('allowances', $salaries->first()?->allowances->map->only(['allowance_type_id', 'kind', 'value'])->all() ?: [[]]); @endphp
                <table class="table" id="allowanceRows" data-lines data-next="{{ count($rows) }}">
                    <thead><tr><th>Allowance</th><th style="width:170px">Kind</th><th style="width:150px">Amount or %</th><th></th></tr></thead>
                    <tbody>
                    @foreach($rows as $i => $row) @include('masters.employees._allowance-row', ['i' => $i, 'row' => $row]) @endforeach
                    </tbody>
                    <template data-row>@include('masters.employees._allowance-row', ['i' => '__i__', 'row' => []])</template>
                </table>
                @foreach($errors->get('allowances.*') as $messages)<div class="text-danger mb-2">{{ $messages[0] }}</div>@endforeach
                <button type="button" class="btn btn-sm btn-light-brand mb-3" data-add-row="#allowanceRows">Add allowance</button>
                <div><button class="btn btn-primary">Save salary</button></div>
            </form>
        </div>
    </div>
    @endcan

    @if($employeeLoans->isNotEmpty())
    <div class="card">
        <div class="card-header"><h5 class="card-title">Loans and advances</h5></div>
        <div class="card-body p-0"><div class="table-responsive">
            <table class="table table-hover mb-0"><thead><tr><th>Date</th><th>Number</th><th>Kind</th><th>Voucher</th><th class="text-end">Amount</th><th class="text-end">Balance</th></tr></thead><tbody>
                @foreach($employeeLoans as $loan)<tr><td class="text-nowrap">{{ $loan->loan_date->format('d M Y') }}</td><td>@can('employee-loans.index')<a href="{{ route('employee-loans.show', $loan) }}">{{ $loan->number }}</a>@else{{ $loan->number }}@endcan</td><td>{{ $loan->title() }}</td><td><x-status-chip :status="$loan->voucher->doc_status" /></td><td class="text-end">@money($loan->amount)</td><td class="text-end">@money($loanBalances[$loan->id] ?? '0')</td></tr>@endforeach
            </tbody></table>
        </div></div>
    </div>
    @endif

    @if($payrollLines->isNotEmpty())
    <div class="card">
        <div class="card-header"><h5 class="card-title">Payroll</h5></div>
        <div class="card-body p-0"><div class="table-responsive">
            <table class="table table-hover mb-0"><thead><tr><th>Month</th><th>Payroll</th><th class="text-end">Earnings</th><th class="text-end">Deductions</th><th class="text-end">Net pay</th></tr></thead><tbody>
                @foreach($payrollLines as $line)<tr><td>{{ $line->run->monthName() }}</td><td>@can('payroll.index')<a href="{{ route('payroll.lines.show', $line) }}">{{ $line->run->number }}</a>@else{{ $line->run->number }}@endcan</td><td class="text-end">@money($line->earnings)</td><td class="text-end">@money($line->deductions)</td><td class="text-end">@money($line->net)</td></tr>@endforeach
            </tbody></table>
        </div></div>
    </div>
    @endif
</div>
