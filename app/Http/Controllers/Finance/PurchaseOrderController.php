<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\StorePurchaseOrderRequest;
use App\Http\Requests\Finance\UpdatePurchaseOrderRequest;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Services\Accounting\Money;
use App\Services\NumberSequenceService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PurchaseOrderController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:purchase-orders.index')->only(['index', 'show', 'exportPdf', 'exportListPdf']);
        $this->middleware('permission:purchase-orders.create')->only(['create', 'store']);
        $this->middleware('permission:purchase-orders.edit')->only(['edit', 'update']);
        $this->middleware('permission:purchase-orders.delete')->only('destroy');
    }

    public function index(Request $request)
    {
        $purchaseOrders = PurchaseOrder::query()->with('supplier')->withSum('liveBills', 'total_amount')->withSum(['expenses' => fn ($q) => $q->notVoided()], 'amount')
            ->when($request->search, fn ($q, $s) => $q->where('po_number', 'like', "%{$s}%"))
            ->when($request->supplier_id, fn ($q, $id) => $q->where('supplier_id', $id))
            ->when($request->from_date, fn ($q) => $q->where('po_date', '>=', $request->from_date))
            ->when($request->to_date, fn ($q) => $q->where('po_date', '<=', $request->to_date))
            ->latest('po_date')
            ->paginate(20)
            ->withQueryString();

        return view('finance.purchase-orders.index', ['purchaseOrders' => $purchaseOrders, 'suppliers' => $this->suppliers()]);
    }

    public function create()
    {
        return view('finance.purchase-orders.create', ['suppliers' => $this->suppliers()]);
    }

    public function store(StorePurchaseOrderRequest $request)
    {
        return DB::transaction(function () use ($request) {
            $data = $request->validated();
            $items = $data['items'];
            unset($data['items']);

            $data['po_number'] = $this->generatePoNumber();
            $data['total_amount'] = $this->calculateItemsTotal($items);
            $data['amount_due'] = $data['total_amount'];

            $purchaseOrder = PurchaseOrder::create($data);
            $this->saveItems($purchaseOrder, $items);

            return redirect()->route('purchase-orders.show', $purchaseOrder)
                ->with('success', "Purchase order {$purchaseOrder->po_number} created successfully.");
        });
    }

    public function show(PurchaseOrder $purchaseOrder)
    {
        $purchaseOrder->load(['items', 'supplier', 'bills', 'expenses.account', 'attachments']);

        return view('finance.purchase-orders.show', ['purchaseOrder' => $purchaseOrder, 'billed' => $billed = $purchaseOrder->billed(), 'left' => $purchaseOrder->unbilled(),
            'status' => PurchaseOrder::billingStatus($purchaseOrder->total_amount, $billed)]);
    }

    public function edit(PurchaseOrder $purchaseOrder)
    {
        $purchaseOrder->load('items');

        return view('finance.purchase-orders.edit', ['purchaseOrder' => $purchaseOrder, 'suppliers' => $this->suppliers()]);
    }

    public function update(UpdatePurchaseOrderRequest $request, PurchaseOrder $purchaseOrder)
    {
        return DB::transaction(function () use ($request, $purchaseOrder) {
            $purchaseOrder = PurchaseOrder::query()->lockForUpdate()->findOrFail($purchaseOrder->id);
            $data = $request->validated();
            $items = $data['items'];
            unset($data['items']);

            $newTotal = $this->calculateItemsTotal($items);

            $billed = $purchaseOrder->billed();
            if (Money::cmp($newTotal, $billed) < 0) {
                return back()->withErrors(['items' => 'The order total can\'t be less than what is already billed ('.Money::format($billed).').'])->withInput();
            }
            if (Money::isPositive($billed) && $purchaseOrder->supplier_id && (int) $data['supplier_id'] !== $purchaseOrder->supplier_id) {
                return back()->withErrors(['supplier_id' => 'This order has bills, so its supplier can\'t change.'])->withInput();
            }

            $data['total_amount'] = $newTotal;
            $data['amount_due'] = Money::max(Money::sub($newTotal, $purchaseOrder->amount_paid), '0');
            $purchaseOrder->update($data);

            $purchaseOrder->items()->delete();
            $this->saveItems($purchaseOrder, $items);

            return redirect()->route('purchase-orders.show', $purchaseOrder)
                ->with('success', 'Purchase order updated successfully.');
        });
    }

    public function destroy(PurchaseOrder $purchaseOrder)
    {
        abort_if(Money::isPositive($purchaseOrder->billed()), 403, 'A purchase order with bills or payments can\'t be deleted.');

        $purchaseOrder->delete();

        return redirect()->route('purchase-orders.index')
            ->with('success', 'Purchase order deleted.');
    }

    public function exportListPdf(Request $request)
    {
        $purchaseOrders = PurchaseOrder::query()
            ->when($request->search, fn ($q, $s) => $q->where('po_number', 'like', "%{$s}%"))
            ->when($request->supplier_id, fn ($q, $id) => $q->where('supplier_id', $id))
            ->with('supplier')->withSum('liveBills', 'total_amount')->withSum(['expenses' => fn ($q) => $q->notVoided()], 'amount')
            ->latest('po_date')
            ->get();

        $pdf = Pdf::loadView('exports.purchase-orders-list-pdf', compact('purchaseOrders'))
            ->setPaper('a4', 'portrait')
            ->setOption('isHtml5ParserEnabled', true)
            ->setOption('isRemoteEnabled', false)
            ->setOption('defaultFont', 'DejaVu Sans');

        return $pdf->stream('PurchaseOrders-'.now()->format('Y-m-d').'.pdf');
    }

    public function exportPdf(PurchaseOrder $purchaseOrder)
    {
        $purchaseOrder->load(['items', 'supplier']);

        $pdf = Pdf::loadView('exports.purchase-order-pdf', ['purchaseOrder' => $purchaseOrder])
            ->setPaper('a4', 'portrait')
            ->setOption('isHtml5ParserEnabled', true)
            ->setOption('isRemoteEnabled', false)
            ->setOption('defaultFont', 'DejaVu Sans');

        return $pdf->stream("PurchaseOrder-{$purchaseOrder->po_number}.pdf");
    }

    private function suppliers()
    {
        return Supplier::query()->vendors()->where('status', true)->orderBy('name')->pluck('name', 'id');
    }

    private function calculateItemsTotal(array $items): string
    {
        return Money::sum(array_map(fn ($item) => Money::mul($item['quantity'], $item['unit_price']), $items));
    }

    private function saveItems(PurchaseOrder $purchaseOrder, array $items): void
    {
        foreach ($items as $item) {
            $purchaseOrder->items()->create([
                'description' => $item['description'],
                'quantity' => $item['quantity'],
                'unit_price' => $item['unit_price'],
                'total_amount' => Money::mul($item['quantity'], $item['unit_price']),
            ]);
        }
    }

    private function generatePoNumber(): string
    {
        $year = now()->year;
        $next = app(NumberSequenceService::class)
            ->next('purchase_order', fn () => (PurchaseOrder::withTrashed()->max('id') ?? 0) + 1);
        $nextSeq = str_pad($next, 5, '0', STR_PAD_LEFT);

        return "PO-{$year}-{$nextSeq}";
    }
}
