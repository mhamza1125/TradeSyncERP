<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\StoreSupplierBillRequest;
use App\Http\Requests\Finance\UpdateSupplierBillRequest;
use App\Models\Currency;
use App\Models\LedgerAccount;
use App\Models\PurchaseOrder;
use App\Models\SettlementAllocation;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Services\Accounting\AccountingSettings;
use App\Services\Finance\SupplierBillService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class SupplierBillController extends Controller
{
    use PostsAfterSaving;

    public function __construct(private readonly AccountingSettings $settings)
    {
        $this->middleware('permission:supplier-bills.index')->only(['index', 'show']);
        $this->middleware('permission:supplier-bills.create')->only(['create', 'store']);
        $this->middleware('permission:supplier-bills.edit')->only(['edit', 'update']);
    }

    public function index(Request $request)
    {
        $bills = SupplierBill::query()->with('supplier')
            ->when($request->supplier_id, fn ($q, $id) => $q->where('supplier_id', $id))
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->when($request->search, fn ($q, $s) => $q->where(fn ($q) => $q->where('number', 'like', "%{$s}%")->orWhere('supplier_reference', 'like', "%{$s}%")))
            ->when($request->from_date, fn ($q, $d) => $q->where('bill_date', '>=', $d))
            ->when($request->to_date, fn ($q, $d) => $q->where('bill_date', '<=', $d))
            ->orderByDesc('bill_date')->orderByDesc('id')->paginate(25)->withQueryString();

        return view('finance.supplier-bills.index', ['bills' => $bills, 'suppliers' => $this->suppliers()]);
    }

    public function create(Request $request)
    {
        $bill = new SupplierBill(['bill_date' => $this->settings->today(), 'currency_code' => $this->settings->baseCurrency(), 'supplier_id' => $request->integer('supplier_id') ?: null]);
        $order = PurchaseOrder::query()->with('items')->find($request->integer('purchase_order_id'));
        if ($order) {
            $bill->fill(['supplier_id' => $order->supplier_id, 'purchase_order_id' => $order->id]);
        }

        return view('finance.supplier-bills.form', $this->formData($bill, $order));
    }

    public function store(StoreSupplierBillRequest $request, SupplierBillService $bills)
    {
        $bill = $bills->save($request->validated());

        return $this->saved(redirect()->route('supplier-bills.show', $bill), $bill, "{$bill->number} saved as a draft.");
    }

    public function show(SupplierBill $supplierBill)
    {
        $supplierBill->load(['supplier', 'purchaseOrder', 'lines.ledgerAccount', 'attachments', 'creator', 'approvedBy', 'journalEntry', 'reversalEntry']);

        return view('finance.supplier-bills.show', ['bill' => $supplierBill, 'settlements' => self::settlements($supplierBill)]);
    }

    public function edit(SupplierBill $supplierBill)
    {
        if (! $supplierBill->isDraft()) {
            return redirect()->route('supplier-bills.show', $supplierBill)->with('error', "{$supplierBill->number} can't be changed any more.");
        }

        return view('finance.supplier-bills.form', $this->formData($supplierBill->load('lines'), $supplierBill->purchaseOrder));
    }

    public function update(UpdateSupplierBillRequest $request, SupplierBill $supplierBill, SupplierBillService $bills)
    {
        $bills->save($request->validated(), $supplierBill);

        return $this->saved(redirect()->route('supplier-bills.show', $supplierBill), $supplierBill, "{$supplierBill->number} saved.");
    }

    /** Receipts or payments matched to one invoice or bill, whatever their state. */
    public static function settlements(Model $document)
    {
        return SettlementAllocation::query()->with('settlement.voucher')->where('document_type', $document->getMorphClass())->where('document_id', $document->getKey())->orderBy('id')->get();
    }

    private function suppliers()
    {
        return Supplier::query()->vendors()->where('status', true)->orderBy('name')->pluck('name', 'id');
    }

    private function formData(SupplierBill $bill, ?PurchaseOrder $order): array
    {
        return ['bill' => $bill, 'order' => $order, 'suppliers' => $this->suppliers(), 'base' => $this->settings->baseCurrency(),
            'currencies' => Currency::query()->where('status', true)->orderBy('currency_code')->pluck('currency_code', 'currency_code'),
            'ledgers' => LedgerAccount::query()->manual()->whereIn('type', ['Expense', 'Asset'])->orderBy('code')->get()->mapWithKeys(fn ($a) => [$a->id => $a->label])];
    }
}
