<?php

namespace App\Services\Finance;

use App\Exceptions\AccountingException;
use App\Models\PurchaseOrder;
use App\Models\SupplierBill;
use App\Services\Accounting\AccountingSettings;
use App\Services\Accounting\Money;
use App\Services\NumberSequenceService;
use Illuminate\Support\Facades\DB;

/** Creates and changes draft supplier bills. Posting is DocumentWorkflow + SupplierBillPoster. */
class SupplierBillService
{
    public function __construct(private readonly NumberSequenceService $numbers, private readonly AccountingSettings $settings) {}

    public function save(array $data, ?SupplierBill $bill = null): SupplierBill
    {
        return DB::transaction(function () use ($data, $bill) {
            if ($bill) {
                $bill = SupplierBill::query()->lockForUpdate()->findOrFail($bill->id);
                if (! $bill->isDraft()) {
                    throw new AccountingException("{$bill->number} can't be changed any more. Reverse it and enter it again.");
                }
            }
            $lines = array_map(fn ($l) => [
                'ledger_account_id' => $l['ledger_account_id'] ?? null, 'description' => $l['description'] ?? null,
                'amount' => Money::of($l['amount']), 'base_amount' => Money::mul($l['amount'], $data['exchange_rate']),
            ], array_values($data['lines']));
            unset($data['lines']);
            $data['total_amount'] = $data['amount_due'] = Money::sum(array_column($lines, 'amount'));
            // The sum of the rounded lines, so the bill balances to the paisa.
            $data['base_total'] = Money::sum(array_column($lines, 'base_amount'));
            $this->checkOrder($data, $bill);

            if ($bill) {
                $bill->update($data + ['updated_by' => auth()->id()]);
                $bill->lines()->delete();
            } else {
                $bill = SupplierBill::create($data + ['number' => $this->numbers->document('BILL', 'supplier_bill', $data['bill_date']), 'doc_status' => 'Draft', 'status' => 'Draft', 'created_by' => auth()->id()]);
            }
            $bill->lines()->createMany($lines);

            return $bill;
        }, 3);
    }

    /** Bills on a purchase order can't add up to more than the order. */
    private function checkOrder(array $data, ?SupplierBill $bill): void
    {
        if (empty($data['purchase_order_id'])) {
            return;
        }
        $order = PurchaseOrder::query()->lockForUpdate()->findOrFail($data['purchase_order_id']);
        if ((int) $order->supplier_id !== (int) $data['supplier_id']) {
            throw new AccountingException("{$order->po_number} belongs to another supplier.");
        }
        if ($data['currency_code'] !== $this->settings->baseCurrency()) {
            throw new AccountingException('Purchase orders are in '.$this->settings->baseCurrency().', so the bill must be too.');
        }
        $left = $order->unbilled($bill?->id);
        if (Money::cmp($data['total_amount'], $left) > 0) {
            throw new AccountingException('Only '.Money::format($left)." of {$order->po_number} is left to bill.");
        }
    }
}
