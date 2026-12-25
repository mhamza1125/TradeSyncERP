<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Controller;
use App\Http\Requests\Payroll\AddPayrollEmployeesRequest;
use App\Http\Requests\Payroll\AdjustPayrollLineRequest;
use App\Http\Requests\Payroll\StorePayrollPaymentRequest;
use App\Http\Requests\Payroll\StorePayrollRunRequest;
use App\Models\Account;
use App\Models\Department;
use App\Models\PayrollLine;
use App\Models\PayrollRun;
use App\Services\Accounting\AccountingSettings;
use App\Services\Payroll\PayrollPaymentService;
use App\Services\Payroll\PayrollService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class PayrollController extends Controller
{
    public function __construct(private readonly PayrollService $payroll, private readonly AccountingSettings $settings)
    {
        $this->middleware('permission:payroll.index')->only(['index', 'show', 'line', 'payslips']);
        $this->middleware('permission:payroll.create')->only(['create', 'store']);
        $this->middleware('permission:payroll.edit')->only(['recalculate', 'addEmployees', 'removeLine', 'adjust']);
        $this->middleware('permission:payroll.pay')->only('pay');
        $this->middleware('permission:salary-figures.view');
    }

    public function index(Request $request)
    {
        $runs = PayrollRun::query()->withCount('lines')
            ->when($request->query('month'), fn ($q, $m) => $q->where('month', $m))->when($request->query('status'), fn ($q, $s) => $q->where('doc_status', $s))
            ->orderByDesc('month')->orderByDesc('id')->paginate(25)->withQueryString();

        return view('payroll.index', ['runs' => $runs, 'left' => $runs->getCollection()->where('doc_status', 'Posted')->mapWithKeys(fn ($r) => [$r->id => $this->payroll->unpaid($r)])]);
    }

    /** Choose the month, then who to pay. */
    public function create(Request $request)
    {
        $today = $this->settings->today();
        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $request->query('month')) ? min($request->query('month'), substr($today, 0, 7)) : substr($today, 0, 7);
        $date = min($today, date('Y-m-t', strtotime("{$month}-01")));

        return view('payroll.create', ['month' => $month, 'today' => $today, 'date' => $date, 'candidates' => $this->payroll->candidates($month)]);
    }

    public function store(StorePayrollRunRequest $request)
    {
        $run = $this->payroll->create($request->validated('month'), $request->validated('run_date'), $request->validated('employee_ids'), $request->validated('note'), $request->user()->id);

        return redirect()->route('payroll.show', $run)->with('success', "{$run->number} calculated for {$run->monthName()}. Check it, then have it approved.");
    }

    public function show(Request $request, PayrollRun $run)
    {
        $run->load(['creator', 'approvedBy', 'journalEntry', 'reversalEntry', 'payments.voucher', 'lines' => fn ($q) => $q->with(['employee', 'components'])]);
        $lines = $run->lines->when($request->query('department_id'), fn ($c, $d) => $c->where('department_id', (int) $d))->sortBy('employee.employee_name', SORT_NATURAL | SORT_FLAG_CASE);

        return view('payroll.show', [
            'run' => $run, 'lines' => $lines, 'departments' => Department::query()->whereIn('id', $run->lines->pluck('department_id'))->orderBy('name')->pluck('name', 'id'),
            'candidates' => $run->isDraft() ? $this->payroll->candidates($run->month) : [], 'unpaid' => $run->isPosted() ? $this->payroll->unpaid($run) : collect(),
            'accounts' => Account::query()->where('status', true)->where('currency', $this->settings->baseCurrency())->orderBy('account_name')->pluck('account_name', 'id'), 'today' => $this->settings->today(),
        ]);
    }

    public function line(PayrollLine $line)
    {
        $line->load(['run', 'employee', 'components.loan']);

        return view('payroll.line', ['line' => $line, 'run' => $line->run, 'mayEdit' => $line->run->isDraft() && auth()->user()->can('payroll.edit')]);
    }

    public function recalculate(PayrollRun $run)
    {
        $this->payroll->recalculate($run);

        return back()->with('success', 'Recalculated. Values you typed were kept.');
    }

    public function addEmployees(AddPayrollEmployeesRequest $request, PayrollRun $run)
    {
        $this->payroll->add($run, $request->validated('employee_ids'));

        return back()->with('success', 'Added.');
    }

    public function removeLine(PayrollLine $line)
    {
        $this->payroll->remove($line);

        return redirect()->route('payroll.show', $line->payroll_run_id)->with('success', 'Removed from this payroll.');
    }

    public function adjust(AdjustPayrollLineRequest $request, PayrollLine $line)
    {
        $this->payroll->adjust($line, $request->validated('values') ?? [], $request->validated('others') ?? []);

        return redirect()->route('payroll.lines.show', $line)->with('success', 'Saved and recalculated.');
    }

    public function pay(StorePayrollPaymentRequest $request, PayrollRun $run, PayrollPaymentService $payments)
    {
        $payment = $payments->create($run, $request->validated(), $request->user());

        return redirect()->route('vouchers.show', $payment->voucher_id)->with('success', "{$payment->voucher->number} prepared. The salaries are paid once it is posted.");
    }

    /** One payslip (?line=) or all of them. */
    public function payslips(Request $request, PayrollRun $run)
    {
        $lines = $run->lines()->with(['employee', 'components.loan'])->when($request->integer('line'), fn ($q, $id) => $q->whereKey($id))->get()->sortBy('employee.employee_name');
        abort_if($lines->isEmpty(), 404);

        return Pdf::loadView('exports.payslips-pdf', ['run' => $run, 'lines' => $lines, 'unpaid' => $this->payroll->unpaid($run), 'loans' => $this->payroll->loanBalances($run, $lines)])
            ->setPaper('a4', 'portrait')->setOption('isRemoteEnabled', false)->stream("payslips-{$run->month}.pdf");
    }
}
