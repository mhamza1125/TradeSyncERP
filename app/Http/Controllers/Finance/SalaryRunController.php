<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\StoreSalaryRunRequest;
use App\Http\Requests\Finance\UpdateSalaryRunLinesRequest;
use App\Models\Account;
use App\Models\AllowanceType;
use App\Models\Employee;
use App\Models\SalaryRun;
use App\Models\Transaction;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SalaryRunController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:salary.index')->only(['index', 'show', 'exportPdf', 'exportListPdf']);
        $this->middleware('permission:salary.create')->only(['create', 'store']);
        $this->middleware('permission:salary.edit')->only(['edit', 'update', 'updateLines']);
        $this->middleware('permission:salary.pay')->only('pay');
        $this->middleware('permission:salary.delete')->only('destroy');
    }

    public function index()
    {
        $runs = SalaryRun::with(['account', 'processedBy'])
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('finance.salary.index', compact('runs'));
    }

    public function create()
    {
        $accounts = Account::where('status', true)->whereIn('account_type', ['Cash', 'Bank'])->get();

        return view('finance.salary.create', compact('accounts'));
    }

    public function store(StoreSalaryRunRequest $request)
    {
        return DB::transaction(function () use ($request) {
            $run = SalaryRun::create([
                'month' => $request->month,
                'working_days' => $request->working_days,
                'off_days' => $request->off_days,
                'remarks' => $request->remarks,
                'account_id' => $request->account_id,
                'processed_by' => auth()->id(),
                'status' => 'Draft',
            ]);

            $employees = Employee::where('status', true)->get();

            foreach ($employees as $employee) {
                $run->lines()->create([
                    'employee_id' => $employee->id,
                    'basic_salary' => $employee->salaryOn(date('Y-m-t', strtotime("{$run->month}-01")))?->basic ?? 0,
                    'bonus' => 0,
                    'deduction' => 0,
                    'advance' => 0,
                    'allowances' => 0,
                ]);
            }

            // The run total is the sum of the lines' stored net pay (one formula, in the DB).
            $run->update(['total_net_payable' => $run->lines()->sum('net_payable')]);

            return redirect()->route('salary.show', $run)
                ->with('success', "Salary run for {$run->month} generated successfully.");
        });
    }

    public function show(SalaryRun $salaryRun)
    {
        $salaryRun->load(['lines.employee', 'lines.lineAllowances.allowanceType', 'account', 'processedBy', 'transaction']);
        $accounts = Account::where('status', true)->whereIn('account_type', ['Cash', 'Bank'])->get();
        $allowanceTypes = AllowanceType::active()->orderBy('name')->get();

        return view('finance.salary.show', compact('salaryRun', 'accounts', 'allowanceTypes'));
    }

    public function edit(SalaryRun $salaryRun)
    {
        abort_if($salaryRun->isPaid(), 403, 'Cannot edit a paid salary run.');
        $accounts = Account::where('status', true)->whereIn('account_type', ['Cash', 'Bank'])->get();

        return view('finance.salary.edit', compact('salaryRun', 'accounts'));
    }

    public function update(StoreSalaryRunRequest $request, SalaryRun $salaryRun)
    {
        abort_if($salaryRun->isPaid(), 403, 'Cannot edit a paid salary run.');

        $salaryRun->update([
            'month' => $request->month,
            'working_days' => $request->working_days,
            'off_days' => $request->off_days,
            'remarks' => $request->remarks,
            'account_id' => $request->account_id,
        ]);

        return redirect()->route('salary.show', $salaryRun)
            ->with('success', "Salary run for {$salaryRun->month} updated successfully.");
    }

    public function updateLines(UpdateSalaryRunLinesRequest $request, SalaryRun $salaryRun)
    {
        abort_if($salaryRun->isPaid(), 403, 'Cannot edit a paid salary run.');

        return DB::transaction(function () use ($request, $salaryRun) {
            // Save header fields if provided
            $headerUpdate = array_filter([
                'account_id' => $request->account_id,
                'working_days' => $request->working_days,
                'off_days' => $request->off_days,
                'remarks' => $request->remarks,
            ], fn ($v) => $v !== null);

            if ($headerUpdate) {
                $salaryRun->update($headerUpdate);
            }

            // Same formula as the page and its help text: Basic ÷ working days ÷ 8 per hour late.
            $workingDays = (int) ($salaryRun->working_days ?: 26);

            foreach ($request->lines as $lineData) {
                $line = $salaryRun->lines()->findOrFail($lineData['id']);
                $leaveDeduct = $lineData['leave_deduction_amount'] ?? 0;
                $allowances = $lineData['allowances'] ?? 0;
                $loanDeduct = $lineData['loan_deduction'] ?? 0;
                // Sync allowance breakdown rows
                $allowancesTotal = 0;
                if (! empty($lineData['line_allowances']) && is_array($lineData['line_allowances'])) {
                    $line->lineAllowances()->delete();
                    foreach ($lineData['line_allowances'] as $la) {
                        if (! empty($la['allowance_type_id']) && isset($la['amount']) && $la['amount'] > 0) {
                            $line->lineAllowances()->create([
                                'allowance_type_id' => $la['allowance_type_id'],
                                'amount' => $la['amount'],
                            ]);
                            $allowancesTotal += $la['amount'];
                        }
                    }
                    $allowances = $allowancesTotal;
                }

                // Per-day wage from the run's working days (26 when not set)
                $dailySalary = $lineData['basic_salary'] / $workingDays;
                $hourlyRate = $dailySalary / 8;
                $lateHours = (int) ($lineData['late_hours'] ?? 0);
                $lateMinutes = (int) ($lineData['late_minutes'] ?? 0);
                $totalLateHours = $lateHours + ($lateMinutes / 60);
                $lateCalculated = round($totalLateHours * $hourlyRate, 2);
                // An entered amount wins, including 0 (a waived deduction); the calculation
                // is used only when no amount was posted.
                $lateDeduct = isset($lineData['late_deduction']) ? (float) $lineData['late_deduction'] : $lateCalculated;

                $line->update([
                    'basic_salary' => $lineData['basic_salary'],
                    'bonus' => $lineData['bonus'] ?? 0,
                    'deduction' => $lineData['deduction'] ?? 0,
                    'advance' => $lineData['advance'] ?? 0,
                    'allowances' => $allowances,
                    'leave_days' => $lineData['leave_days'] ?? 0,
                    'leave_deduction_amount' => $leaveDeduct,
                    'total_leaves' => $lineData['total_leaves'] ?? 0,
                    'deductible_leaves' => $lineData['deductible_leaves'] ?? 0,
                    'loan_balance' => $lineData['loan_balance'] ?? 0,
                    'loan_deduction' => $loanDeduct,
                    'late_hours' => $lateHours,
                    'late_minutes' => $lineData['late_minutes'] ?? 0,
                    'late_deduction_calculated' => $lateCalculated,
                    'late_deduction' => $lateDeduct,
                    'remarks' => $lineData['remarks'] ?? null,
                ]);
            }

            // The run total is the sum of the lines' stored net pay (one formula, in the DB).
            $total = (float) $salaryRun->lines()->sum('net_payable');
            $salaryRun->update(['total_net_payable' => $total]);

            if ($request->wantsJson()) {
                return response()->json(['success' => true, 'total' => $total]);
            }

            return redirect()->route('salary.show', $salaryRun)
                ->with('success', 'Salary lines updated.');
        });
    }

    public function exportListPdf(Request $request)
    {
        $salaryRuns = SalaryRun::with(['account'])
            ->when($request->status, fn ($q) => $q->where('status', $request->status))
            ->withCount('lines')
            ->orderByDesc('month')
            ->get();

        $pdf = Pdf::loadView('exports.salary-runs-list-pdf', compact('salaryRuns'))
            ->setPaper('a4', 'portrait')
            ->setOption('isHtml5ParserEnabled', true)
            ->setOption('isRemoteEnabled', false)
            ->setOption('defaultFont', 'DejaVu Sans');

        return $pdf->stream('SalaryRuns-'.now()->format('Y-m-d').'.pdf');
    }

    public function exportPdf(SalaryRun $salaryRun)
    {
        $salaryRun->load(['lines.employee', 'lines.lineAllowances.allowanceType', 'account', 'processedBy']);

        $pdf = Pdf::loadView('exports.salary-run-pdf', compact('salaryRun'))
            ->setPaper('a4', 'landscape')
            ->setOption('isHtml5ParserEnabled', true)
            ->setOption('isRemoteEnabled', false)
            ->setOption('defaultFont', 'DejaVu Sans');

        return $pdf->stream("SalaryRun-{$salaryRun->month}.pdf");
    }

    /**
     * Only a Draft run can be deleted: it has no transaction yet, so nothing in the cash
     * book changes. A paid run is a financial record and is never deleted (docs/FINANCE_RULES.md).
     * Lines and their allowances go with it (cascadeOnDelete).
     */
    public function destroy(SalaryRun $salaryRun)
    {
        $deleted = DB::transaction(function () use ($salaryRun) {
            // Re-read under a lock so a run being paid at the same moment can't be deleted.
            $run = SalaryRun::whereKey($salaryRun->id)->lockForUpdate()->firstOrFail();
            if ($run->isPaid() || $run->transaction_id) {
                return false;
            }
            $run->delete();

            return true;
        });

        if (! $deleted) {
            return back()->with('error', "A paid salary run can't be deleted: it is part of the cash book.");
        }

        return redirect()->route('salary.index')
            ->with('success', "Draft salary run for {$salaryRun->month} deleted.");
    }

    public function pay(Request $request, SalaryRun $salaryRun)
    {
        abort_if($salaryRun->isPaid(), 403, 'Already paid.');

        return DB::transaction(function () use ($request, $salaryRun) {
            $request->validate([
                'payment_date' => ['required', 'date'],
            ]);

            $transaction = Transaction::create([
                'transaction_date' => $request->payment_date,
                'transaction_type' => 'Salary',
                'reference_type' => 'salary_run',
                'reference_id' => $salaryRun->id,
                'debit_account_id' => $salaryRun->account_id,
                'credit_account_id' => $salaryRun->account_id,
                'amount' => $salaryRun->total_net_payable,
                'remarks' => "Salary for {$salaryRun->month}",
                'created_by' => auth()->id(),
            ]);

            $salaryRun->update([
                'status' => 'Paid',
                'payment_date' => $request->payment_date,
                'transaction_id' => $transaction->id,
            ]);

            if ($request->wantsJson()) {
                return response()->json(['success' => true]);
            }

            return redirect()->route('salary.show', $salaryRun)
                ->with('success', 'Salary run marked as paid.');
        });
    }
}
