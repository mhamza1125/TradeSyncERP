<?php

namespace App\Services\Accounting;

use App\Exceptions\AccountingException;
use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\Voucher;
use App\Services\Payroll\LoanService;
use App\Services\Payroll\PayrollPaymentService;
use Illuminate\Database\Eloquent\Model;

class VoucherPoster implements DocumentPoster
{
    /** Voucher purpose => the service that owns the document behind it. */
    private const SOURCES = [
        'settlement' => SettlementService::class, 'loan' => LoanService::class, 'salary_advance' => LoanService::class,
        'loan_repayment' => LoanService::class, 'payroll' => PayrollPaymentService::class,
    ];

    public function __construct(
        private readonly PostingService $posting,
        private readonly BalanceService $balances,
        private readonly AccountingSettings $settings,
    ) {}

    /** @param Voucher $document */
    public function post(Model $document): ?JournalEntry
    {
        $this->source($document)?->prepare($document);

        return $this->posting->post($this->draft($document->refresh()));
    }

    /** @param Voucher $document */
    public function reverse(Model $document, string $date, string $reason): ?JournalEntry
    {
        $this->source($document)?->reversing($document, $date);

        return $this->posting->reverse($document->journalEntry, $date, $reason);
    }

    /** @param Voucher $document */
    public function saved(Model $document): void
    {
        $this->source($document)?->saved($document);
    }

    public function draft(Voucher $v): JournalDraft
    {
        // Lock first: the PKR value of a foreign account's money must not change while it is being used.
        $cash = Account::query()->with('ledgerAccount')->whereIn('id', array_filter([$v->account_id, $v->to_account_id]))
            ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        if ($v->account_id && $cash[$v->account_id]->currency !== $v->currency) {
            throw new AccountingException("{$v->number} was entered in {$v->currency}, but {$cash[$v->account_id]->account_name} is a {$cash[$v->account_id]->currency} account. Cancel it and enter it again.");
        }
        $base = $this->settings->baseCurrency();
        $date = $v->voucher_date->toDateString();
        $draft = new JournalDraft($date, $v->type, "voucher:{$v->id}:post", $v->describe(), $v, $v->number);

        foreach ($v->lines()->with('ledgerAccount')->get() as $line) {
            $debit = ! Money::isZero($line->base_debit) || ! Money::isZero($line->debit);
            $draft->line($debit ? 'debit' : 'credit', $line->ledgerAccount, $debit ? $line->base_debit : $line->base_credit, [
                'currency' => $line->currency, 'fc' => $debit ? $line->debit : $line->credit, 'rate' => $line->exchange_rate,
                'party_type' => $line->party_type, 'party_id' => $line->party_id, 'description' => $line->description,
            ]);
        }

        if ($v->isReceipt()) {
            $draft->debit($cash[$v->account_id]->ledgerAccount, $v->base_total, ['currency' => $v->currency, 'fc' => $v->total, 'rate' => $v->exchange_rate]);
        } elseif ($v->isPayment() || $v->type === 'CONTRA') {
            $value = $this->moneyOut($draft, $cash[$v->account_id], $v->total, $date, $v->exchange_rate, $base);
            if ($v->type === 'CONTRA') {
                $to = $cash[$v->to_account_id];
                $in = $to->currency === $base ? $v->to_amount : $value;
                $draft->debit($to->ledgerAccount, $in, ['currency' => $to->currency, 'fc' => $v->to_amount, 'rate' => Money::div($in, $v->to_amount, 6)]);
            }
        }

        $difference = $draft->difference();
        if (! Money::isZero($difference)) {
            if ($v->type === 'OB') {
                $draft->credit($this->settings->account('opening_balance_equity'), $difference);
            } elseif ($v->currency !== $base || ($v->type === 'CONTRA' && $cash[$v->to_account_id]->currency !== $base)) {
                $draft->credit($this->settings->account('exchange_difference'), $difference, ['description' => 'Exchange difference']);
            }
            // Anything else is a mistake: PostingService refuses it as unbalanced.
        }

        return $draft;
    }

    /** Take money out of a cash/bank account: at face value in PKR, at average cost in a foreign currency. */
    private function moneyOut(JournalDraft $draft, Account $account, string $amount, string $date, string $rate, string $base): string
    {
        $value = $account->currency === $base ? Money::of($amount) : $this->balances->carryingValue($account, $amount, $date, $rate);
        $draft->credit($account->ledgerAccount, $value, ['currency' => $account->currency, 'fc' => $amount, 'rate' => $account->currency === $base ? '1' : Money::div($value, $amount, 6)]);

        return $value;
    }

    private function source(Voucher $voucher): ?VoucherSource
    {
        $class = self::SOURCES[$voucher->purpose] ?? null;

        return $class ? app($class) : null;
    }
}
