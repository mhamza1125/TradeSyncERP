<?php

namespace App\Models\Concerns;

use App\Exceptions\AccountingException;
use App\Models\JournalLine;
use App\Models\Settlement;

/** A customer or supplier with invoices, bills, payments or journal entries stays: their ledger and open documents need them. */
trait KeepsAccountingRecords
{
    protected static function bootKeepsAccountingRecords(): void
    {
        static::deleting(function (self $party) {
            if ($party->hasAccountingRecords()) {
                throw new AccountingException("{$party->display_name} has invoices, bills, payments or orders, so they can't be deleted. Make them inactive instead.");
            }
        });
    }

    public function hasAccountingRecords(): bool
    {
        $party = ['party_type' => self::PARTY, 'party_id' => $this->id];

        return $this->accountingDocuments() || Settlement::query()->where($party)->exists() || JournalLine::query()->where($party)->exists();
    }
}
