<?php

namespace App\Services\Accounting;

use App\Exceptions\AccountingException;
use App\Models\Account;
use App\Models\CustomerInvoice;
use App\Models\LedgerAccount;
use App\Models\Settlement;
use App\Models\SupplierBill;
use App\Models\Voucher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Customer receipts and supplier payments, use of advances, and refunds. A document is always cleared at its own
 * rate; whatever the money was worth above or below that is exchange gain or loss (docs/POSTING_MAP.md).
 */
class SettlementService implements VoucherSource
{
    /** Largest difference allowed between a typed bank amount and amount × rate, to absorb the bank's rounding. */
    private const BANK_ROUNDING = '1.00';

    public function __construct(
        private readonly VoucherService $vouchers,
        private readonly DocumentBalances $balances,
        private readonly BalanceService $ledger,
        private readonly AccountingSettings $settings,
    ) {}

    /** @param array<string, mixed> $data validated by StoreSettlementRequest; allocations = [document id => amount] */
    public function create(array $data): Settlement
    {
        return DB::transaction(function () use ($data) {
            $kind = $data['kind'];
            $settlement = new Settlement([
                'party_type' => $data['party_type'], 'party_id' => $data['party_id'], 'kind' => $kind, 'settle_date' => $data['settle_date'],
                'account_id' => $kind === 'apply_advance' ? null : $data['account_id'], 'currency' => $data['currency'],
                'exchange_rate' => $data['currency'] === $this->settings->baseCurrency() ? '1' : ($data['exchange_rate'] ?? '1'),
                'remarks' => $data['remarks'] ?? null, 'created_by' => auth()->id(),
            ]);
            $allocations = array_filter(array_map(fn ($a) => Money::of($a), $data['allocations'] ?? []), fn ($a) => Money::isPositive($a));
            $allocated = Money::sum($allocations);
            $settlement->amount = $kind === 'apply_advance' ? $allocated : Money::of($data['amount']);
            foreach (['withholding_tax', 'deduction', 'bank_charges'] as $field) {
                $settlement->$field = Money::of($data[$field] ?? '0');
            }
            if (Money::isPositive($settlement->deduction)) {
                $settlement->deduction_account_id = $data['deduction_account_id'] ?? $this->settings->account('customer_deductions')->id;
            }
            $settlement->advance = $kind === 'money' ? Money::sub(Money::add($settlement->amount, $settlement->withholding_tax, $settlement->deduction), $allocated) : '0.00';
            if (Money::isNegative($settlement->advance)) {
                throw new AccountingException('More is matched to documents than was received or paid.');
            }
            $settlement->bank_amount = $this->bankAmount($settlement, $data['bank_amount'] ?? null, $data['exact_bank_amount'] ?? false);
            $settlement->save();
            foreach ($allocations as $id => $amount) {
                $settlement->allocations()->create(['document_type' => $this->documentClass($settlement), 'document_id' => $id, 'amount' => $amount]);
            }

            $documents = $this->lockDocuments($settlement);
            $account = $settlement->account;
            $rate = $account === null || $account->currency === $this->settings->baseCurrency() ? '1' : $settlement->exchange_rate;
            $lines = $this->lines($settlement, $documents);
            $total = $account ? $settlement->bank_amount : Money::sum(array_column($lines, 'base_debit'));
            $voucher = $this->vouchers->generate('settlement', $settlement, $account, ! $settlement->isMoneyIn(), $data['settle_date'], $total, $rate, $lines, [
                ...($data['voucher'] ?? []),
                'paid_to' => $settlement->partyName(), 'cheque_no' => $data['cheque_no'] ?? null, 'cheque_date' => $data['cheque_date'] ?? null,
                'narration' => $data['remarks'] ?? $settlement->title().($documents->isEmpty() ? '' : ': '.$documents->map->documentLabel()->implode(', ')),
            ]);
            $settlement->update(['voucher_id' => $voucher->id]);

            return $settlement;
        }, 3);
    }

    /** The voucher is about to post: other receipts or credit notes may have been posted since it was entered. */
    public function prepare(Voucher $voucher): void
    {
        $settlement = Settlement::query()->findOrFail($voucher->source_id);
        $lines = $this->lines($settlement, $this->lockDocuments($settlement));
        $this->vouchers->replaceLines($voucher, $lines);
        if (! $voucher->account_id) {
            // A journal voucher's total follows its lines. It is the system's own figure, so it may change after approval.
            Voucher::query()->whereKey($voucher->id)->update(['total' => $t = Money::sum(array_column($lines, 'base_debit')), 'base_total' => $t]);
        }
    }

    public function reversing(Voucher $voucher, string $date): void
    {
        $settlement = Settlement::query()->findOrFail($voucher->source_id);
        $this->lockDocuments($settlement, check: false);
        $this->lockParty($settlement);
        if ($settlement->kind === 'money' && Money::isPositive($settlement->advance)) {
            $lowest = $this->ledger->lowestAdvance($this->advanceAccount($settlement), $settlement->party_id, $settlement->currency, $date);
            if (Money::cmp($lowest, $settlement->advance) < 0) {
                throw new AccountingException("The advance of {$settlement->currency} ".Money::format($settlement->advance).' from this voucher has already been used or refunded. Reverse that first.');
            }
            // Advances are used at their average rate: taking this one back at its own rate could leave PKR on an empty advance.
            [$fc, $pkr] = $this->advance($settlement->party_type, $settlement->party_id, $settlement->currency);
            $fc = Money::sub($fc, $settlement->advance);
            $pkr = Money::sub($pkr, Money::mul($settlement->advance, $settlement->exchange_rate));
            if (Money::isZero($fc) ? ! Money::isZero($pkr) : ! Money::isPositive($pkr)) {
                throw new AccountingException('Other advances were used at the average exchange rate of all advances, this one included. Reverse the use of the advance first, then this voucher, then use the advance again.');
            }
        }
    }

    public function saved(Voucher $voucher): void
    {
        $settlement = Settlement::query()->findOrFail($voucher->source_id);
        $this->lockDocuments($settlement, check: false)->each->syncStatus();
    }

    /** @return Collection<int, Model> by document id */
    private function lockDocuments(Settlement $settlement, bool $check = true): Collection
    {
        $allocations = $settlement->allocations()->get();
        $documents = $this->documentClass($settlement)::query()->whereIn('id', $allocations->pluck('document_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        if (! $check) {
            return $documents;
        }
        foreach ($allocations as $allocation) {
            $document = $documents[$allocation->document_id] ?? throw new AccountingException('A selected document no longer exists.');
            $label = $document->documentLabel();
            $party = $settlement->isCustomer() ? $document->customer_id : $document->supplier_id;
            if ($party !== $settlement->party_id || $document->currency_code !== $settlement->currency) {
                throw new AccountingException("{$label} belongs to someone else or is in another currency.");
            }
            [$due] = $this->balances->outstanding($document);
            if (Money::cmp($allocation->amount, $due) > 0) {
                throw new AccountingException("Only {$settlement->currency} ".Money::format($due)." is owed on {$label}.");
            }
            if ($settlement->settle_date->toDateString() < $document->documentDate()) {
                throw new AccountingException("{$label} is dated after this. Record the money as an advance, then use the advance.");
            }
            $allocation->update(['base_amount' => $this->balances->bookValue($document, $allocation->amount)]);
        }

        return $documents;
    }

    /** @return list<array<string, mixed>> voucher lines; the cash/bank side is the voucher's own header */
    private function lines(Settlement $s, Collection $documents): array
    {
        $base = $this->settings->baseCurrency();
        $party = ['party_type' => $s->party_type, 'party_id' => $s->party_id];
        // A customer's receivable is credited, a supplier's payable is debited.
        [$clear, $other] = $s->isCustomer() ? ['credit', 'debit'] : ['debit', 'credit'];
        $lines = [];
        $add = function (string $side, LedgerAccount $account, string $fc, string $pkr, string $currency, string $rate, ?string $text = null, array $party = []) use (&$lines, $base) {
            if (Money::isZero($fc) && Money::isZero($pkr)) {
                return;
            }
            $lines[] = ['ledger_account_id' => $account->id, 'description' => $text, 'currency' => $currency, 'exchange_rate' => $currency === $base ? '1' : $rate,
                $side => $fc, "base_{$side}" => $pkr, ($side === 'debit' ? 'base_credit' : 'base_debit') => '0.00'] + $party;
        };

        $control = $this->settings->account($s->isCustomer() ? 'receivables' : 'payables');
        foreach ($s->allocations()->orderBy('document_id')->get() as $a) {
            $document = $documents[$a->document_id];
            $add($clear, $control, $a->amount, $a->base_amount, $s->currency, $document->exchange_rate, $document->documentLabel(), $party);
        }
        $advances = $this->advanceAccount($s);
        if ($s->kind === 'money') {
            $add($clear, $advances, $s->advance, Money::mul($s->advance, $s->exchange_rate), $s->currency, $s->exchange_rate, 'Advance', $party);
        } else {
            $value = $this->takeAdvance($s, $advances);
            $add($other, $advances, $s->amount, $value, $s->currency, Money::div($value, $s->amount, 6), $s->title(), $party);
        }
        if (Money::isPositive($s->withholding_tax)) {
            $add('debit', $this->settings->account('withholding_tax_receivable'), $s->withholding_tax, Money::mul($s->withholding_tax, $s->exchange_rate), $s->currency, $s->exchange_rate, 'Tax withheld by the customer', $party);
        }
        if (Money::isPositive($s->deduction)) {
            $add('debit', LedgerAccount::query()->findOrFail($s->deduction_account_id), $s->deduction, Money::mul($s->deduction, $s->exchange_rate), $s->currency, $s->exchange_rate, 'Deducted by the customer', $party);
        }

        $account = $s->account;
        $foreignAccount = $account && $account->currency !== $base;
        if ($account && Money::isPositive($s->bank_charges)) {
            $rate = $foreignAccount ? $s->exchange_rate : '1';
            $add('debit', $this->settings->account('bank_charges'), $s->bank_charges, Money::mul($s->bank_charges, $rate), $account->currency, $rate);
        }

        // Money leaving a foreign account goes out at its book value, so VoucherPoster works out that difference.
        if (! ($foreignAccount && ! $s->isMoneyIn())) {
            $cash = $account ? Money::mul($s->bank_amount, $foreignAccount ? $s->exchange_rate : '1') : '0.00';
            $difference = Money::add(Money::sub(Money::sum(array_column($lines, 'base_debit')), Money::sum(array_column($lines, 'base_credit'))), $s->isMoneyIn() ? $cash : Money::neg($cash));
            $side = Money::isPositive($difference) ? 'credit' : 'debit';
            $gap = Money::isNegative($difference) ? Money::neg($difference) : $difference;
            $add($side, $this->settings->account('exchange_difference'), $gap, $gap, $base, '1', 'Exchange difference');
        }

        return $lines;
    }

    /** PKR book value of the advance being used: its average cost, as for foreign bank accounts. */
    private function takeAdvance(Settlement $s, LedgerAccount $advances): string
    {
        $this->lockParty($s);
        $date = $s->settle_date->toDateString();
        $lowest = $this->ledger->lowestAdvance($advances, $s->party_id, $s->currency, $date);
        if (Money::cmp($s->amount, $lowest) > 0) {
            throw new AccountingException("Only {$s->currency} ".Money::format(Money::max($lowest, '0')).' of unused advance is available on '.$s->settle_date->format('d M Y').'.');
        }
        [$fc, $pkr] = $this->advance($s->party_type, $s->party_id, $s->currency, $date);

        return Money::cmp($s->amount, $fc) === 0 ? $pkr : Money::share($pkr, $s->amount, $fc);
    }

    /** @return array{0: string, 1: string} unused advance of a party in one currency, and its PKR value */
    public function advance(string $partyType, int $partyId, string $currency, ?string $date = null): array
    {
        $account = $this->settings->account($partyType === 'customer' ? 'customer_advances' : 'supplier_advances');
        $row = $this->ledger->lines($account, $date)->where('jl.party_id', $partyId)->where('jl.currency', $currency)->sharedLock()
            ->selectRaw('COALESCE(SUM(jl.fc_debit - jl.fc_credit), 0) AS fc, COALESCE(SUM(jl.debit - jl.credit), 0) AS pkr')->first();

        return $partyType === 'customer' ? [Money::neg(Money::of($row->fc)), Money::neg(Money::of($row->pkr))] : [Money::of($row->fc), Money::of($row->pkr)];
    }

    /** What reaches or leaves the cash/bank account, in that account's currency. */
    private function bankAmount(Settlement $s, ?string $typed, bool $exact): string
    {
        if ($s->kind === 'apply_advance') {
            return '0.00';
        }
        $account = Account::query()->findOrFail($s->account_id);
        $base = $this->settings->baseCurrency();
        if (! in_array($account->currency, [$base, $s->currency], true)) {
            throw new AccountingException("{$account->account_name} is a {$account->currency} account. Choose one in {$base} or {$s->currency}.");
        }
        $gross = $account->currency === $s->currency ? $s->amount : Money::mul($s->amount, $s->exchange_rate);
        $amount = $s->isMoneyIn() ? Money::sub($gross, $s->bank_charges) : Money::add($gross, $s->bank_charges);
        if ($typed !== null && $typed !== '') {
            $gap = Money::sub($typed, $amount);
            // Converted payments keep the amount the bank really paid; the rest is exchange difference.
            if (! $exact && ($account->currency === $s->currency ? ! Money::isZero($gap) : Money::cmp(ltrim($gap, '-'), self::BANK_ROUNDING) > 0)) {
                throw new AccountingException("The bank amount doesn't agree: amount × rate ".($s->isMoneyIn() ? 'less' : 'plus').' charges is '.$account->currency.' '.Money::format($amount).'. Check the rate and the charges.');
            }
            $amount = Money::of($typed);
        }
        if (! Money::isPositive($amount)) {
            throw new AccountingException('Nothing is left after the bank charges.');
        }

        return $amount;
    }

    private function advanceAccount(Settlement $s): LedgerAccount
    {
        return $this->settings->account($s->isCustomer() ? 'customer_advances' : 'supplier_advances');
    }

    /** One advance of a party can't be used twice at the same moment. */
    private function lockParty(Settlement $s): void
    {
        JournalDraft::PARTIES[$s->party_type]::query()->withTrashed()->whereKey($s->party_id)->lockForUpdate()->first();
    }

    private function documentClass(Settlement $s): string
    {
        return $s->isCustomer() ? CustomerInvoice::class : SupplierBill::class;
    }
}
