<?php

namespace App\Services\Accounting;

use App\Models\Customer;
use App\Models\Employee;
use App\Models\LedgerAccount;
use App\Models\Supplier;
use Illuminate\Database\Eloquent\Model;

/** What a document wants to post. PostingService checks and stores it. */
final class JournalDraft
{
    public const PARTIES = ['customer' => Customer::class, 'supplier' => Supplier::class, 'employee' => Employee::class];

    /** @var list<array<string, mixed>> */
    public array $lines = [];

    public ?int $reversalOfId = null;

    /** Skip the checks for enough cash and active accounts: only for the data conversion and the year's closing entry. */
    public bool $historical = false;

    public function __construct(
        public readonly string $date,
        public readonly string $type,
        public readonly string $key,
        public readonly ?string $narration = null,
        public readonly ?Model $source = null,
        public readonly ?string $reference = null,
    ) {}

    /**
     * Add a line. $side is 'debit' or 'credit'; $amount is PKR. A negative amount moves to the other side; zero is skipped.
     *
     * @param  array{currency?: string, fc?: string, rate?: string, party_type?: ?string, party_id?: ?int, description?: ?string}  $extra
     */
    public function line(string $side, LedgerAccount $account, string $amount, array $extra = []): self
    {
        $amount = Money::of($amount);
        $fc = Money::of($extra['fc'] ?? $amount);
        if (Money::isZero($amount) && Money::isZero($fc)) {
            return $this;
        }
        if (Money::isNegative($amount) || Money::isNegative($fc)) {
            $side = $side === 'debit' ? 'credit' : 'debit';
            [$amount, $fc] = [Money::neg($amount), Money::neg($fc)];
        }
        $this->lines[] = [
            'account' => $account,
            'debit' => $side === 'debit' ? $amount : '0.00',
            'credit' => $side === 'credit' ? $amount : '0.00',
            'fc_debit' => $side === 'debit' ? $fc : '0.00',
            'fc_credit' => $side === 'credit' ? $fc : '0.00',
            'currency' => $extra['currency'] ?? null,
            'exchange_rate' => $extra['rate'] ?? '1',
            'party_type' => $extra['party_type'] ?? null,
            'party_id' => $extra['party_id'] ?? null,
            'description' => isset($extra['description']) ? mb_substr($extra['description'], 0, 500) : null,
        ];

        return $this;
    }

    public function debit(LedgerAccount $account, string $amount, array $extra = []): self
    {
        return $this->line('debit', $account, $amount, $extra);
    }

    public function credit(LedgerAccount $account, string $amount, array $extra = []): self
    {
        return $this->line('credit', $account, $amount, $extra);
    }

    /** Debits minus credits so far, in PKR. */
    public function difference(): string
    {
        return Money::sub(Money::sum(array_column($this->lines, 'debit')), Money::sum(array_column($this->lines, 'credit')));
    }
}
