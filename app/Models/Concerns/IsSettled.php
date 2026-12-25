<?php

namespace App\Models\Concerns;

use App\Services\Accounting\DocumentBalances;
use App\Services\Accounting\Money;

/**
 * A customer invoice or supplier bill: what is still owed on it, and a status that follows from that.
 * amount_paid, amount_due and status are stored for lists only; syncStatus() is the one place that writes them.
 */
trait IsSettled
{
    public function changeableAfterDraft(): array
    {
        return ['amount_paid', 'amount_due', 'amount_credited', 'status'];
    }

    /** Recalculate from the posted settlements and credit notes. */
    public function syncStatus(): void
    {
        $settled = app(DocumentBalances::class)->settled($this);
        $due = $this->isPosted() ? Money::sub($this->total_amount, $settled['paid'], $settled['credited']) : ($this->isEnded() ? '0.00' : $this->total_amount);
        $this->fill(['amount_paid' => $settled['paid'], 'amount_due' => $due, 'status' => match (true) {
            $this->isEnded() => 'Cancelled',
            ! $this->isPosted() => 'Draft',
            Money::isZero($due) => 'Paid',
            Money::cmp($due, $this->total_amount) < 0 => 'Partial',
            default => $this->openStatus(),
        }]);
        if (in_array('amount_credited', $this->getFillable(), true)) {
            $this->fill(['amount_credited' => $settled['credited']]);
        }
        $this->save();
    }

    public function isEnded(): bool
    {
        return in_array($this->doc_status, ['Cancelled', 'Reversed'], true);
    }

    abstract public function openStatus(): string;

    abstract public function documentDate(): string;
}
