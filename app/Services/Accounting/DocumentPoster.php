<?php

namespace App\Services\Accounting;

use App\Models\JournalEntry;
use Illuminate\Database\Eloquent\Model;

/** What one kind of document does when DocumentWorkflow posts or reverses it. Always inside a transaction, with the document locked. */
interface DocumentPoster
{
    /** Post the document; null when it has nothing to book. */
    public function post(Model $document): ?JournalEntry;

    /** Undo the posting on $date, or throw when undoing it would leave something else wrong. */
    public function reverse(Model $document, string $date, string $reason): ?JournalEntry;

    /** After any change of state was stored: update whatever depends on it. */
    public function saved(Model $document): void;
}
