<?php

namespace App\Services\Accounting;

use App\Exceptions\AccountingException;
use App\Models\Account;
use App\Models\LedgerAccount;
use App\Models\Voucher;
use App\Services\NumberSequenceService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Creates and changes draft vouchers. Posting is DocumentWorkflow + VoucherPoster. */
class VoucherService
{
    public function __construct(private readonly NumberSequenceService $numbers, private readonly AccountingSettings $settings) {}

    /** A voucher entered on the voucher screen. $data is validated by SaveVoucherRequest. */
    public function save(array $data, ?Voucher $voucher = null): Voucher
    {
        return DB::transaction(function () use ($data, $voucher) {
            if ($voucher) {
                $voucher = Voucher::query()->lockForUpdate()->findOrFail($voucher->id);
                if (! $voucher->isEditable()) {
                    throw new AccountingException("{$voucher->number} can't be changed any more.");
                }
            }
            $base = $this->settings->baseCurrency();
            $type = $voucher->type ?? $data['type'];
            $account = isset($data['account_id']) ? Account::query()->findOrFail($data['account_id']) : null;
            $currency = $account->currency ?? $base;
            $rate = $currency === $base ? '1' : (string) ($data['exchange_rate'] ?? '1');
            $lines = $this->lines($data['lines'] ?? [], $type, $currency, $rate, $base);

            if ($type === 'CONTRA') {
                $to = Account::query()->findOrFail($data['to_account_id']);
                $total = Money::of($data['amount']);
                $toAmount = $to->currency === $currency ? $total : Money::of($data['to_amount']);
                $rate = match (true) {
                    $currency === $base => '1',
                    $to->currency === $base => Money::div($toAmount, $total, 6),
                    default => $rate,
                };
            } else {
                $journal = in_array($type, ['JV', 'OB'], true);
                $total = $journal
                    ? Money::max(Money::sum(array_column($lines, 'base_debit')), Money::sum(array_column($lines, 'base_credit')))
                    : Money::sum(array_map(fn ($l) => Money::add($l['debit'], $l['credit']), $lines));
            }

            $attributes = [
                'voucher_date' => $data['voucher_date'], 'account_id' => $account?->id, 'to_account_id' => isset($to) ? $to->id : null,
                'currency' => $currency, 'exchange_rate' => $rate,
                'total' => $total,
                // The sum of the rounded lines, so the voucher balances to the paisa.
                'base_total' => $type === 'CONTRA' ? Money::mul($total, $rate)
                    : (($journal ?? false) ? $total : Money::sum(array_map(fn ($l) => Money::add($l['base_debit'], $l['base_credit']), $lines))),
                'to_amount' => $toAmount ?? null, 'paid_to' => $data['paid_to'] ?? null,
                'cheque_no' => $data['cheque_no'] ?? null, 'cheque_date' => $data['cheque_date'] ?? null, 'narration' => $data['narration'] ?? null,
            ];
            if ($voucher) {
                $voucher->update($attributes + ['updated_by' => auth()->id()]);
                $voucher->lines()->delete();
            } else {
                $voucher = Voucher::create($attributes + ['type' => $type, 'number' => $data['number'] ?? $this->number($type, $data['voucher_date']), 'doc_status' => 'Draft', 'created_by' => auth()->id()]);
            }
            $voucher->lines()->createMany($lines);

            return $voucher;
        });
    }

    /**
     * A payment, receipt or (without an account) journal voucher made by another document. $lines name their own currency and PKR values.
     *
     * @param  list<array<string, mixed>>  $lines  ledger_account_id, party_type/id, currency, exchange_rate, debit/credit, base_debit/base_credit
     */
    public function generate(string $purpose, Model $source, ?Account $account, bool $payment, string $date, string $total, string $rate, array $lines, array $extra = []): Voucher
    {
        return DB::transaction(function () use ($purpose, $source, $account, $payment, $date, $total, $rate, $lines, $extra) {
            $type = $account ? Voucher::typeFor($account, $payment) : 'JV';
            $voucher = Voucher::create($extra + [
                'type' => $type, 'number' => $extra['number'] ?? $this->number($type, $date), 'voucher_date' => $date, 'account_id' => $account?->id,
                'currency' => $account->currency ?? $this->settings->baseCurrency(), 'exchange_rate' => $rate, 'total' => $total, 'base_total' => Money::mul($total, $rate),
                'purpose' => $purpose, 'source_type' => $source->getMorphClass(), 'source_id' => $source->getKey(),
                'doc_status' => 'Draft', 'created_by' => auth()->id(),
            ]);
            $this->replaceLines($voucher, $lines);

            return $voucher;
        });
    }

    public function replaceLines(Voucher $voucher, array $lines): void
    {
        $voucher->lines()->delete();
        $voucher->lines()->createMany(array_map(fn ($l, $i) => ['line_no' => $i + 1] + $l, array_values($lines), array_keys(array_values($lines))));
    }

    /** One PKR line for generate(). */
    public static function line(LedgerAccount $account, string $side, string $amount, ?string $partyType = null, ?int $partyId = null, ?string $description = null): array
    {
        return ['ledger_account_id' => $account->id, 'party_type' => $partyType, 'party_id' => $partyId, 'description' => $description,
            $side => Money::of($amount), "base_{$side}" => Money::of($amount)];
    }

    public function number(string $type, string $date): string
    {
        return $this->numbers->document($type === 'CONTRA' ? 'CTR' : $type, 'voucher:'.strtolower($type), $date);
    }

    /** @return list<array<string, mixed>> */
    private function lines(array $rows, string $type, string $currency, string $rate, string $base): array
    {
        $accounts = LedgerAccount::query()->with('cashBankAccount')->findMany(array_column($rows, 'ledger_account_id'))->keyBy('id');
        $lines = [];
        foreach (array_values($rows) as $i => $row) {
            if (in_array($type, ['JV', 'OB'], true)) {
                $currency = $accounts[$row['ledger_account_id']]->cashBankAccount->currency ?? $base;
                $rate = $currency === $base ? '1' : (string) $row['exchange_rate'];
                [$debit, $credit] = [Money::of($row['debit'] ?? '0'), Money::of($row['credit'] ?? '0')];
            } else {
                $payment = in_array($type, Voucher::PAYMENTS, true);
                [$debit, $credit] = $payment ? [Money::of($row['amount']), '0.00'] : ['0.00', Money::of($row['amount'])];
            }
            $lines[] = [
                'line_no' => $i + 1, 'ledger_account_id' => $row['ledger_account_id'], 'party_type' => $row['party_type'] ?? null,
                'party_id' => $row['party_id'] ?? null, 'description' => $row['description'] ?? null, 'currency' => $currency, 'exchange_rate' => $rate,
                'debit' => $debit, 'credit' => $credit, 'base_debit' => Money::mul($debit, $rate), 'base_credit' => Money::mul($credit, $rate),
            ];
        }

        return $lines;
    }
}
