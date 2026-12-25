<?php

namespace App\Models\Concerns;

use App\Exceptions\AccountingException;
use App\Models\JournalEntry;
use App\Models\User;
use App\Support\WorkflowColumns;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Draft → Approved → Posted → (Reversed), or Cancelled before posting. Only DocumentWorkflow changes doc_status.
 * Once a document is no longer a draft, nothing but its workflow columns can change, whatever code tries.
 */
trait HasWorkflow
{
    protected static function bootHasWorkflow(): void
    {
        static::updating(function ($doc) {
            $status = $doc->getOriginal('doc_status');
            $changed = array_diff(array_keys($doc->getDirty()), WorkflowColumns::names(), $doc->changeableAfterDraft(), ['updated_at']);
            if ($changed && $status !== null && $status !== 'Draft') {
                throw new AccountingException("{$doc->documentLabel()} is {$status}, so it can't be changed.".($status === 'Posted' ? ' Correct it with a reversal.' : ''));
            }
        });
        static::deleting(function ($doc) {
            if ($doc->doc_status !== null) {
                throw new AccountingException("{$doc->documentLabel()} can't be deleted. Cancel or reverse it instead.");
            }
        });
    }

    public function initializeHasWorkflow(): void
    {
        $this->mergeFillable([...WorkflowColumns::names(), 'created_by']);
        $this->mergeCasts(['approved_at' => 'datetime', 'posted_at' => 'datetime', 'cancelled_at' => 'datetime', 'reversed_on' => 'date']);
    }

    /** Columns kept up to date by the system after posting (for example a calculated status). */
    public function changeableAfterDraft(): array
    {
        return [];
    }

    /** "CPV-2026-00001" for messages. */
    abstract public function documentLabel(): string;

    public function isDraft(): bool
    {
        return $this->doc_status === 'Draft';
    }

    public function isPosted(): bool
    {
        return $this->doc_status === 'Posted';
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function postedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function reversalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'reversal_entry_id');
    }
}
