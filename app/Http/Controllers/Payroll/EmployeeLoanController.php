<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Finance\PostsAfterSaving;
use App\Http\Requests\Payroll\SkipInstallmentRequest;
use App\Http\Requests\Payroll\StoreEmployeeLoanRequest;
use App\Http\Requests\Payroll\StoreLoanRepaymentRequest;
use App\Models\Account;
use App\Models\Employee;
use App\Models\EmployeeLoan;
use App\Models\LoanInstallment;
use App\Services\Accounting\AccountingSettings;
use App\Services\Accounting\Money;
use App\Services\Payroll\LoanService;
use Illuminate\Http\Request;

/** Employee loans and salary advances. */
class EmployeeLoanController extends Controller
{
    use PostsAfterSaving;

    public function __construct(private readonly LoanService $loans, private readonly AccountingSettings $settings)
    {
        $this->middleware('permission:employee-loans.index')->only(['index', 'show']);
        $this->middleware('permission:employee-loans.create')->only(['create', 'store', 'repay', 'skip']);
        $this->middleware('permission:salary-figures.view');
    }

    public function index(Request $request)
    {
        $balances = $this->loans->balances();
        $loans = EmployeeLoan::query()->with(['employee', 'voucher'])->when($request->query('employee_id'), fn ($q, $id) => $q->where('employee_id', $id))
            ->when(in_array($request->query('kind'), ['loan', 'advance'], true), fn ($q) => $q->where('kind', $request->query('kind')))
            ->when($request->boolean('open'), fn ($q) => $q->whereIn('id', $balances->filter(fn ($b) => Money::isPositive($b))->keys()))
            ->orderByDesc('loan_date')->orderByDesc('id')->paginate(25)->withQueryString();

        return view('payroll.loans.index', compact('loans', 'balances') + ['employees' => Employee::query()->withTrashed()->orderBy('employee_name')->pluck('employee_name', 'id')]);
    }

    public function create(Request $request)
    {
        $today = $this->settings->today();

        return view('payroll.loans.create', ['kind' => $request->query('kind') === 'advance' ? 'advance' : 'loan', 'today' => $today, 'accounts' => $this->accounts(),
            'employees' => Employee::query()->employedBetween($today, $today)->orderBy('employee_name')->pluck('employee_name', 'id')]);
    }

    public function store(StoreEmployeeLoanRequest $request)
    {
        $loan = $this->loans->create($request->validated(), $request->user());

        return $this->saved(redirect()->route('employee-loans.show', $loan), $loan->voucher, "{$loan->number} saved. It counts once its voucher {$loan->voucher->number} is posted.");
    }

    public function show(EmployeeLoan $loan)
    {
        $loan->load(['employee', 'voucher.creator', 'voucher.approvedBy', 'voucher.journalEntry', 'voucher.reversalEntry', 'account', 'installments', 'repayments.voucher']);

        return view('payroll.loans.show', ['loan' => $loan, 'balance' => $this->loans->balance($loan), 'movements' => $this->loans->movements([$loan->id])->orderBy('date')->orderByDesc('amount')->get(),
            'accounts' => $this->accounts(), 'today' => $this->settings->today()]);
    }

    public function repay(StoreLoanRepaymentRequest $request, EmployeeLoan $loan)
    {
        $repayment = $this->loans->repay($loan, $request->validated(), $request->user());

        return $this->saved(redirect()->route('employee-loans.show', $loan), $repayment->voucher, "{$repayment->voucher->number} prepared. The balance changes once it is posted.");
    }

    public function skip(SkipInstallmentRequest $request, LoanInstallment $installment)
    {
        $this->loans->skip($installment, $request->validated('reason'), $request->user());

        return redirect()->route('employee-loans.show', $installment->employee_loan_id)->with('success', 'Month skipped. The instalment moved to the end of the schedule.');
    }

    private function accounts()
    {
        return Account::query()->where('status', true)->where('currency', $this->settings->baseCurrency())->orderBy('account_name')->pluck('account_name', 'id');
    }
}
