<?php

namespace App\Services\Accounting;

use App\Exceptions\AccountingException;
use App\Models\JournalEntry;
use App\Models\PayrollRun;
use App\Models\Voucher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Shows the books as if documents that are still drafts were posted. They really are posted, by the same code and
 * with the same checks, inside a database transaction that is always undone: a preview can't differ from the real thing.
 */
class PostingPreview
{
    /** Posting takes a few hundredths of a second each, and other people's postings wait meanwhile. */
    public const LIMIT = 200;

    /** @var array<int, true> journal entries that exist only in the preview */
    private array $entries = [];

    /** @var list<array{document: string, problem: string}> documents that could not be posted as they are */
    public array $problems = [];

    public int $count = 0;

    public function __construct(private readonly DocumentWorkflow $workflow, private readonly SalaryPrivacy $privacy) {}

    /**
     * Post $documents, call $do, undo everything and return what $do returned.
     *
     * @param  iterable<Model>  $documents
     */
    public function with(iterable $documents, callable $do): mixed
    {
        $this->entries = $this->problems = [];
        $this->count = 0;
        DB::beginTransaction();
        try {
            activity()->withoutLogs(function () use ($documents) {
                foreach ($documents as $document) {
                    try {
                        $entry = DB::transaction(fn () => $this->post($document));
                        if ($entry) {
                            $this->entries[$entry->id] = true;
                        }
                        $this->count++;
                    } catch (AccountingException $e) {
                        $hidden = $this->privacy->applies() && ($document instanceof PayrollRun || ($document instanceof Voucher && $document->isSalary()));
                        $this->problems[] = ['document' => $document->documentLabel(), 'problem' => $hidden ? 'it can\'t be posted as it is.' : $e->getMessage()];
                    }
                }
            });

            return $do($this);
        } finally {
            DB::rollBack();
        }
    }

    public function isDraft(int $entryId): bool
    {
        return isset($this->entries[$entryId]);
    }

    /** Drafts and approved documents dated up to $to, oldest first; on one day invoices and bills come before the money. @return list<Model> */
    public function waiting(string $to): array
    {
        $rows = [];
        foreach (array_values(DocumentWorkflow::DOCUMENTS) as $order => $type) {
            foreach ($this->query($type, $to)->orderBy($type['date'])->orderBy('id')->limit(self::LIMIT)->get() as $doc) {
                $rows[] = [$doc->{$type['date']}->toDateString(), $order, $doc->getKey(), $doc];
            }
        }
        usort($rows, fn ($a, $b) => array_slice($a, 0, 3) <=> array_slice($b, 0, 3));

        return array_column(array_slice($rows, 0, self::LIMIT), 3);
    }

    public function countWaiting(string $to): int
    {
        return array_sum(array_map(fn ($type) => $this->query($type, $to)->count(), DocumentWorkflow::DOCUMENTS));
    }

    private function query(array $type, string $to): Builder
    {
        return $type['model']::query()->whereIn('doc_status', ['Draft', 'Approved'])->where($type['date'], '<=', $to);
    }

    private function post(Model $document): ?JournalEntry
    {
        // Who approves it is not the question here.
        $document->newQuery()->whereKey($document->getKey())->toBase()->update(['doc_status' => 'Approved']);
        $copy = $document->newQuery()->findOrFail($document->getKey());
        $this->workflow->post($copy);

        return $copy->journalEntry()->first();
    }
}
