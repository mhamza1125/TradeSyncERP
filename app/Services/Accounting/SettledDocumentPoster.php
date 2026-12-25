<?php

namespace App\Services\Accounting;

use App\Exceptions\AccountingException;
use App\Models\JournalEntry;
use Illuminate\Database\Eloquent\Model;

/** Shared by customer invoices and supplier bills: one journal, and no reversal while something is settled against it. */
abstract class SettledDocumentPoster implements DocumentPoster
{
    public function __construct(
        protected readonly PostingService $posting,
        protected readonly AccountingSettings $settings,
        protected readonly DocumentBalances $balances,
    ) {}

    abstract public function draft(Model $document): JournalDraft;

    public function post(Model $document): ?JournalEntry
    {
        return $this->posting->post($this->draft($document));
    }

    public function reverse(Model $document, string $date, string $reason): ?JournalEntry
    {
        $settled = $this->balances->settled($document);
        if (Money::isPositive(Money::add($settled['paid'], $settled['credited']))) {
            throw new AccountingException("{$document->documentLabel()} has receipts, payments or credit notes. Reverse those first.");
        }
        $last = $this->balances->lastSettledOn($document);
        if ($last && $date < $last) {
            throw new AccountingException('The reversal date can\'t be before '.date('d M Y', strtotime($last)).', when this document was last settled.');
        }

        return $this->posting->reverse($document->journalEntry, $date, $reason);
    }

    public function saved(Model $document): void
    {
        $document->syncStatus();
    }
}
