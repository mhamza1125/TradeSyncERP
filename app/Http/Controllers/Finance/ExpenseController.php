<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Expense;
use App\Models\ExpenseHead;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;

/** Expenses recorded before double-entry, read-only. New expenses are vouchers (VoucherController). */
class ExpenseController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:expenses.index')->only(['index', 'show', 'exportPdf', 'exportSinglePdf']);
    }

    public function index(Request $request)
    {
        $expenses = Expense::with(['expenseHead', 'account'])
            ->when($request->expense_head_id, fn ($q) => $q->where('expense_head_id', $request->expense_head_id))
            ->when($request->account_id, fn ($q) => $q->where('account_id', $request->account_id))
            ->when($request->from_date, fn ($q) => $q->where('expense_date', '>=', $request->from_date))
            ->when($request->to_date, fn ($q) => $q->where('expense_date', '<=', $request->to_date))
            ->latest('expense_date')
            ->paginate(20)
            ->withQueryString();

        $expenseHeads = ExpenseHead::where('status', true)->orderBy('expense_name')->get();
        $accounts = Account::where('status', true)->orderBy('account_name')->get();

        return view('finance.expenses.index', compact('expenses', 'expenseHeads', 'accounts'));
    }

    public function show(Expense $expense)
    {
        $expense->load(['expenseHead', 'account', 'transaction']);

        return view('finance.expenses.show', compact('expense'));
    }

    public function exportSinglePdf(Expense $expense)
    {
        $expense->load(['expenseHead', 'account', 'transaction.creator']);

        $pdf = Pdf::loadView('exports.expense-single-pdf', compact('expense'))
            ->setPaper('a4', 'portrait')
            ->setOption('isHtml5ParserEnabled', true)
            ->setOption('isRemoteEnabled', false)
            ->setOption('defaultFont', 'DejaVu Sans');

        return $pdf->stream("Expense-{$expense->id}.pdf");
    }

    public function exportPdf(Request $request)
    {
        $expenses = Expense::with(['expenseHead', 'account', 'transaction.creator'])
            ->when($request->expense_head_id, fn ($q) => $q->where('expense_head_id', $request->expense_head_id))
            ->when($request->account_id, fn ($q) => $q->where('account_id', $request->account_id))
            ->when($request->from_date, fn ($q) => $q->where('expense_date', '>=', $request->from_date))
            ->when($request->to_date, fn ($q) => $q->where('expense_date', '<=', $request->to_date))
            ->latest('expense_date')
            ->get();

        $filters = array_filter([
            'Expense Head' => $request->expense_head_id
                ? optional(ExpenseHead::find($request->expense_head_id))->expense_name
                : null,
            'Account' => $request->account_id
                ? optional(Account::find($request->account_id))->account_name
                : null,
            'From Date' => $request->from_date
                ? Carbon::parse($request->from_date)->format('d M Y')
                : null,
            'To Date' => $request->to_date
                ? Carbon::parse($request->to_date)->format('d M Y')
                : null,
        ]);

        $total = $expenses->sum('amount');

        $pdf = Pdf::loadView('exports.expenses-pdf', compact('expenses', 'filters', 'total'))
            ->setPaper('a4', 'portrait')
            ->setOption('isHtml5ParserEnabled', true)
            ->setOption('isRemoteEnabled', false)
            ->setOption('defaultFont', 'sans-serif');

        $filename = 'Expenses-'.now()->format('Y-m-d').'.pdf';

        return $pdf->stream($filename);
    }
}
