@extends('index')
@section('title', 'Old salary sheet - TradeSyncERP')
@section('content')
<x-ts.page :title="'Salary sheet '.$salaryRun->month" :crumbs="['Payroll' => route('payroll.index'), 'Old salary sheets' => route('salary.index'), $salaryRun->month]">
    <x-slot:actions><a class="btn btn-light-brand" target="_blank" href="{{ route('salary.export-pdf', $salaryRun) }}"><i class="feather-download me-2"></i>PDF</a></x-slot:actions>
    <p class="text-muted">Made before payroll was introduced. It can be read but not changed. Status: {{ $salaryRun->status }}{{ $salaryRun->payment_date ? ', paid on '.$salaryRun->payment_date->format('d M Y').' from '.($salaryRun->account?->account_name ?? '—') : '' }}.</p>
    @if($salaryRun->isPaid()) @include('partials.old-record', ['transaction' => $salaryRun->transaction]) @endif
    <div class="card"><div class="card-body p-0"><div class="table-responsive"><table class="table mb-0">
        <thead><tr><th>Employee</th><th class="text-end">Basic</th><th class="text-end">Bonus</th><th class="text-end">Allowances</th><th class="text-end">Deduction</th><th class="text-end">Leave</th><th class="text-end">Late</th><th class="text-end">Loan</th><th class="text-end">Advance</th><th class="text-end">Net</th></tr></thead>
        <tbody>
        @forelse($salaryRun->lines as $line)
            <tr><td>{{ $line->employee?->employee_name ?? '—' }}</td>@foreach(['basic_salary', 'bonus', 'allowances', 'deduction', 'leave_deduction_amount', 'late_deduction', 'loan_deduction', 'advance', 'net_payable'] as $f)<td class="text-end">@money($line->$f)</td>@endforeach</tr>
        @empty <x-ts.empty :cols="10" text="No employees." />
        @endforelse
        </tbody>
        <tfoot><tr><th colspan="9">Total</th><th class="text-end">@money($salaryRun->total_net_payable)</th></tr></tfoot>
    </table></div></div></div>
</x-ts.page>
@endsection
