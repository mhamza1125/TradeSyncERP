<?php

namespace App\Services\Accounting;

use App\Models\JournalEntry;
use Illuminate\Database\Eloquent\Model;

/** What one kind of document does when DocumentWorkflow posts, reverses or cancels it. Always inside a transaction, with the document locked. */
interface DocumentPoster
{
    /** Post the document; null when it has nothing to book. */
    public function post(Model $document): ?JournalEntry;

    /** Undo the posting on $date and restore whatever the document settled. */
    public function reverse(Model $document, string $date, string $reason): ?JournalEntry;

    public function cancelled(Model $document): void;
}
