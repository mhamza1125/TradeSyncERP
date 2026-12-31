<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\StoreCustomerInvoiceRequest;
use App\Http\Requests\Finance\UpdateCustomerInvoiceRequest;
use App\Models\Bank;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\CustomerInvoice;
use App\Models\InspectionType;
use App\Models\Supplier;
use App\Services\Accounting\AccountingSettings;
use App\Services\Finance\CustomerInvoiceService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class CustomerInvoiceController extends Controller
{
    use PostsAfterSaving;

    public function __construct(private readonly AccountingSettings $settings)
    {
        $this->middleware('permission:customer-invoices.index')->only(['index', 'show', 'exportPdf', 'exportListPdf']);
        $this->middleware('permission:customer-invoices.create')->only(['create', 'store']);
        $this->middleware('permission:customer-invoices.edit')->only(['edit', 'update']);
    }

    public function index(Request $request)
    {
        $invoices = CustomerInvoice::with('customer')
            ->when($request->search, fn ($q, $s) => $q->where('invoice_number', 'like', "%{$s}%"))
            ->when($request->customer_id, fn ($q) => $q->where('customer_id', $request->customer_id))
            ->when($request->status, fn ($q, $s) => $s === 'Overdue' ? $q->overdue() : $q->where('status', $s))
            ->when($request->from_date, fn ($q) => $q->where('invoice_date', '>=', $request->from_date))
            ->when($request->to_date, fn ($q) => $q->where('invoice_date', '<=', $request->to_date))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        $customers = Customer::where('status', true)->orderBy('customer_name')->get();

        return view('finance.customer-invoices.index', compact('invoices', 'customers'));
    }

    public function create()
    {
        return view('finance.customer-invoices.create', $this->formData());
    }

    public function store(StoreCustomerInvoiceRequest $request, CustomerInvoiceService $invoices)
    {
        $invoice = $invoices->save($request->validated());

        return $this->saved(redirect()->route('customer-invoices.show', $invoice), $invoice, "Invoice {$invoice->invoice_number} saved as a draft.");
    }

    public function show(CustomerInvoice $customerInvoice)
    {
        $customerInvoice->load(['customer.currency', 'bank', 'items.supplier', 'items.inspectionType', 'attachments', 'creditNotes', 'creator', 'approvedBy', 'journalEntry', 'reversalEntry']);

        return view('finance.customer-invoices.show', ['customerInvoice' => $customerInvoice, 'settlements' => SupplierBillController::settlements($customerInvoice)]);
    }

    public function edit(CustomerInvoice $customerInvoice)
    {
        if (! $customerInvoice->isDraft()) {
            return redirect()->route('customer-invoices.show', $customerInvoice)->with('error', "{$customerInvoice->invoice_number} can't be changed any more. Use a credit note or a reversal.");
        }

        return view('finance.customer-invoices.edit', ['customerInvoice' => $customerInvoice->load(['items', 'attachments'])] + $this->formData());
    }

    public function update(UpdateCustomerInvoiceRequest $request, CustomerInvoice $customerInvoice, CustomerInvoiceService $invoices)
    {
        $invoices->save($request->validated(), $customerInvoice);

        return redirect()->route('customer-invoices.show', $customerInvoice)->with('success', "Invoice {$customerInvoice->invoice_number} saved.");
    }

    private function formData(): array
    {
        return [
            'customers' => Customer::with('currency')->where('status', true)->orderBy('customer_name')->get(),
            'suppliers' => Supplier::factories()->orderBy('name')->get(),
            'inspectionTypes' => InspectionType::where('status', true)->orderBy('name')->get(),
            'banks' => Bank::where('status', true)->orderBy('bank_name')->get(),
            'currencies' => Currency::query()->where('status', true)->orderBy('currency_code')->pluck('currency_code', 'currency_code'),
            'base' => $this->settings->baseCurrency(), 'today' => $this->settings->today(),
        ];
    }

    public function exportListPdf(Request $request)
    {
        $invoices = CustomerInvoice::with('customer')
            ->when($request->customer_id, fn ($q) => $q->where('customer_id', $request->customer_id))
            ->when($request->status, fn ($q, $s) => $s === 'Overdue' ? $q->overdue() : $q->where('status', $s))
            ->when($request->from_date, fn ($q) => $q->where('invoice_date', '>=', $request->from_date))
            ->when($request->to_date, fn ($q) => $q->where('invoice_date', '<=', $request->to_date))
            ->latest('invoice_date')
            ->get();

        $pdf = Pdf::loadView('exports.customer-invoices-list-pdf', compact('invoices'))
            ->setPaper('a4', 'portrait')
            ->setOption('isHtml5ParserEnabled', true)
            ->setOption('isRemoteEnabled', false)
            ->setOption('defaultFont', 'DejaVu Sans');

        return $pdf->stream('CustomerInvoices-'.now()->format('Y-m-d').'.pdf');
    }

    public function exportPdf(CustomerInvoice $customerInvoice)
    {
        $customerInvoice->load(['customer.currency', 'bank', 'items.supplier', 'items.inspectionType']);

        $pdf = Pdf::loadView('exports.customer-invoice-pdf', ['invoice' => $customerInvoice])
            ->setPaper('a4', 'portrait')
            ->setOption('isHtml5ParserEnabled', true)
            ->setOption('isRemoteEnabled', false)
            ->setOption('defaultFont', 'DejaVu Sans');

        return $pdf->stream('Invoice-'.$this->safeFilenamePart($customerInvoice->invoice_number).'.pdf');
    }

    /**
     * Make a value safe to use inside a PDF filename. Invoice numbers are
     * admin-configurable (Company Settings → Invoice Number Pattern) and may
     * contain "/" (e.g. "TS/26/13"), which Content-Disposition filenames
     * cannot include — so this strips anything outside a safe filename
     * character set instead of assuming a fixed invoice number format.
     */
    private function safeFilenamePart(string $value): string
    {
        return trim(preg_replace('/[^A-Za-z0-9._-]+/', '-', $value), '-');
    }
}
