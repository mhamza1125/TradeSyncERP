<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\StoreCreditNoteRequest;
use App\Models\CreditNote;
use App\Models\CustomerInvoice;
use App\Models\LedgerAccount;
use App\Services\Accounting\AccountingSettings;
use App\Services\Accounting\Money;
use App\Services\NumberSequenceService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CreditNoteController extends Controller
{
    use PostsAfterSaving;

    public function __construct(private readonly AccountingSettings $settings)
    {
        $this->middleware('permission:credit-notes.index')->only(['index', 'show', 'print']);
        $this->middleware('permission:credit-notes.create')->only(['create', 'store']);
    }

    public function index(Request $request)
    {
        $notes = CreditNote::query()->with('invoice.customer')
            ->when($request->status, fn ($q, $s) => $q->where('doc_status', $s))
            ->when($request->search, fn ($q, $s) => $q->where(fn ($q) => $q->where('number', 'like', "%{$s}%")->orWhereHas('invoice', fn ($q) => $q->where('invoice_number', 'like', "%{$s}%"))))
            ->orderByDesc('credit_date')->orderByDesc('id')->paginate(25)->withQueryString();

        return view('finance.credit-notes.index', compact('notes'));
    }

    public function create(CustomerInvoice $customerInvoice)
    {
        if (! $customerInvoice->isPosted() || ! Money::isPositive($customerInvoice->amount_due)) {
            return redirect()->route('customer-invoices.show', $customerInvoice)->with('error', 'Only an issued invoice with something still owed can be credited.');
        }

        return view('finance.credit-notes.create', [
            'invoice' => $customerInvoice, 'today' => $this->settings->today(), 'income' => $this->settings->account('inspection_income')->id,
            'accounts' => LedgerAccount::query()->manual()->whereIn('type', ['Income', 'Expense'])->orderBy('code')->get()->mapWithKeys(fn ($a) => [$a->id => $a->label]),
        ]);
    }

    public function store(StoreCreditNoteRequest $request, CustomerInvoice $customerInvoice, NumberSequenceService $numbers)
    {
        $data = $request->validated();
        $note = DB::transaction(fn () => CreditNote::create(['tax_amount' => $data['tax_amount'] ?? '0'] + $data + [
            'customer_invoice_id' => $customerInvoice->id, 'number' => $numbers->document('CN', 'credit_note', $data['credit_date']),
            'base_amount' => Money::mul($data['amount'], $customerInvoice->exchange_rate), 'doc_status' => 'Draft', 'created_by' => $request->user()->id,
        ]));

        return $this->saved(redirect()->route('credit-notes.show', $note), $note, "{$note->number} saved as a draft.");
    }

    public function show(CreditNote $creditNote)
    {
        return view('finance.credit-notes.show', ['note' => $creditNote->load(['invoice.customer', 'ledgerAccount', 'creator', 'approvedBy', 'journalEntry', 'reversalEntry'])]);
    }

    public function print(CreditNote $creditNote)
    {
        return Pdf::loadView('exports.credit-note-pdf', ['note' => $creditNote->load('invoice.customer')])->setPaper('a4')->setOption('isRemoteEnabled', false)->stream("{$creditNote->number}.pdf");
    }
}
