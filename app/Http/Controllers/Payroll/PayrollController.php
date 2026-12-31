<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Finance\PostsAfterSaving;
use App\Http\Requests\Payroll\AddPayrollEmployeesRequest;
use App\Http\Requests\Payroll\AdjustPayrollLineRequest;
use App\Http\Requests\Payroll\StorePayrollPaymentRequest;
use App\Http\Requests\Payroll\StorePayrollRunRequest;
use App\Models\Account;
use App\Models\Department;
use App\Models\PayrollLine;
use App\Models\PayrollRun;
use App\Services\Accounting\AccountingSettings;
use App\Services\Accounting\Money;
use App\Services\Payroll\PayrollPaymentService;
use App\Services\Payroll\PayrollService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class PayrollController extends Controller
{
    use PostsAfterSaving;

    public function __construct(private readonly PayrollService $payroll, private readonly AccountingSettings $settings)
    {
        $this->middleware('permission:payroll.index')->only(['index', 'show', 'line', 'payslips', 'sheet']);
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

        return redirect()->route('payroll.show', $run)->with('success', "{$run->number} calculated for {$run->monthName()}. Check it, then post it.");
    }

    public function show(Request $request, PayrollRun $run)
    {
        $run->load(['creator', 'approvedBy', 'journalEntry', 'reversalEntry', 'payments.voucher', 'lines' => fn ($q) => $q->with(['employee', 'components'])]);
        $lines = $run->lines->when($request->query('department_id'), fn ($c, $d) => $c->where('department_id', (int) $d))->sortBy('employee.employee_name', SORT_NATURAL | SORT_FLAG_CASE);

        return view('payroll.show', [
            'run' => $run, 'lines' => $lines, 'sheet' => $this->sheetRows($lines), 'departments' => Department::query()->whereIn('id', $run->lines->pluck('department_id'))->orderBy('name')->pluck('name', 'id'),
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

        return $this->saved(redirect()->route('vouchers.show', $payment->voucher_id), $payment->voucher, "{$payment->voucher->number} prepared. The salaries are paid once it is posted.");
    }

    /** One payslip (?line=) or all of them. */
    public function payslips(Request $request, PayrollRun $run)
    {
        $lines = $run->lines()->with(['employee', 'components.loan'])->when($request->integer('line'), fn ($q, $id) => $q->whereKey($id))->get()->sortBy('employee.employee_name');
        abort_if($lines->isEmpty(), 404);

        return Pdf::loadView('exports.payslips-pdf', ['run' => $run, 'lines' => $lines, 'unpaid' => $this->payroll->unpaid($run), 'loans' => $this->payroll->loanBalances($run, $lines)])
            ->setPaper('a4', 'portrait')->setOption('isRemoteEnabled', false)->stream("payslips-{$run->month}.pdf");
    }

    /** The salary sheet of the run (?department_id= for one department), landscape: it has too many columns for portrait. */
    public function sheet(Request $request, PayrollRun $run)
    {
        $department = $request->integer('department_id') ?: null;
        $lines = $run->lines()->with(['employee', 'components'])->when($department, fn ($q, $d) => $q->where('department_id', $d))->get()
            ->sortBy(fn ($l) => mb_strtolower(($l->department ?: '~').'|'.$l->employee->employee_name));
        abort_if($lines->isEmpty(), 404);

        return Pdf::loadView('exports.payroll-sheet-pdf', ['run' => $run, 'lines' => $lines, 'department' => $department ? Department::query()->whereKey($department)->value('name') : null])
            ->setPaper('a4', 'landscape')->setOption('isRemoteEnabled', false)->stream("salary-sheet-{$run->month}.pdf");
    }

    /**
     * The salary-sheet columns of each line (earnings and deductions grouped as on the printed
     * sheet) and their totals, so the view prints amounts without adding them up.
     *
     * @return array{rows: array<int, array<string, string>>, totals: array<string, string>}
     */
    private function sheetRows($lines): array
    {
        $kinds = ['basic' => ['basic'], 'allowance' => ['allowance'], 'overtime' => ['overtime'],
            'time' => ['absence', 'late'], 'loans' => ['loan', 'advance'], 'other' => ['other', 'penalty', 'brought_forward']];
        $rows = [];
        $totals = [];
        foreach ($lines as $line) {
            $row = array_map(fn ($k) => $line->total(...$k), $kinds) + ['gross' => $line->earnings, 'deductions' => $line->deductions, 'net' => $line->net];
            $rows[$line->id] = $row;
            foreach ($row as $k => $v) {
                $totals[$k] = Money::add($totals[$k] ?? '0', $v);
            }
        }

        return ['rows' => $rows, 'totals' => $totals];
    }
}
