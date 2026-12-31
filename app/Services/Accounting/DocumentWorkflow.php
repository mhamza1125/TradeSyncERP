<?php

namespace App\Services\Accounting;

use App\Exceptions\AccountingException;
use App\Models\CreditNote;
use App\Models\CustomerInvoice;
use App\Models\PayrollRun;
use App\Models\SupplierBill;
use App\Models\User;
use App\Models\Voucher;
use App\Services\Payroll\PayrollService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** The one way a document moves between Draft, Approved, Posted, Cancelled and Reversed. */
class DocumentWorkflow
{
    /** Route type => model, poster, permission prefix, show route, date column. */
    public const DOCUMENTS = [
        'customer-invoices' => ['model' => CustomerInvoice::class, 'poster' => CustomerInvoicePoster::class, 'permission' => 'customer-invoices', 'show' => 'customer-invoices.show', 'date' => 'invoice_date'],
        'credit-notes' => ['model' => CreditNote::class, 'poster' => CreditNotePoster::class, 'permission' => 'credit-notes', 'show' => 'credit-notes.show', 'date' => 'credit_date'],
        'supplier-bills' => ['model' => SupplierBill::class, 'poster' => SupplierBillPoster::class, 'permission' => 'supplier-bills', 'show' => 'supplier-bills.show', 'date' => 'bill_date'],
        'payroll' => ['model' => PayrollRun::class, 'poster' => PayrollService::class, 'permission' => 'payroll', 'show' => 'payroll.show', 'date' => 'run_date'],
        'vouchers' => ['model' => Voucher::class, 'poster' => VoucherPoster::class, 'permission' => 'vouchers', 'show' => 'vouchers.show', 'date' => 'voucher_date'],
    ];

    public function __construct(private readonly AccountingSettings $settings) {}

    public function approve(Model $doc, User $by): void
    {
        $this->change($doc, ['Draft'], 'approved', function (Model $doc) use ($by) {
            if (! $this->canApprove($doc, $by)) {
                throw new AccountingException('A second person must approve this: you entered or last changed it.');
            }

            return ['doc_status' => 'Approved', 'approved_by' => $by->id, 'approved_at' => now(), 'status_reason' => null];
        });
    }

    /** Back to draft, so it can be changed. The approval is removed. */
    public function unapprove(Model $doc): void
    {
        $this->change($doc, ['Approved'], 'returned to draft', fn () => ['doc_status' => 'Draft', 'approved_by' => null, 'approved_at' => null]);
    }

    public function post(Model $doc, ?User $by = null): void
    {
        $this->change($doc, ['Approved'], 'posted', function (Model $doc) use ($by) {
            $entry = $this->poster($doc)->post($doc);

            return ['doc_status' => 'Posted', 'posted_by' => $by?->id, 'posted_at' => now(), 'journal_entry_id' => $entry?->id];
        });
    }

    /** Both steps in one. Where no second person is needed there is no approval to give, so none is recorded. */
    public function approveAndPost(Model $doc, User $by): void
    {
        DB::transaction(function () use ($doc, $by) {
            if ($this->needsApproval(self::typeOf($doc))) {
                $this->approve($doc, $by);
            } else {
                $this->change($doc, ['Draft'], 'released', fn () => ['doc_status' => 'Approved', 'status_reason' => null]);
            }
            $this->post($doc, $by);
        }, 3);
    }

    public function cancel(Model $doc, User $by, string $reason): void
    {
        $this->change($doc, ['Draft', 'Approved'], 'cancelled', function (Model $doc) use ($by, $reason) {
            return ['doc_status' => 'Cancelled', 'cancelled_by' => $by->id, 'cancelled_at' => now(), 'status_reason' => $reason];
        });
    }

    public function reverse(Model $doc, User $by, string $date, string $reason): void
    {
        $this->change($doc, ['Posted'], 'reversed', function (Model $doc) use ($by, $date, $reason) {
            $entry = $this->poster($doc)->reverse($doc, $date, $reason);

            return ['doc_status' => 'Reversed', 'reversed_by' => $by->id, 'reversed_on' => $date, 'status_reason' => $reason, 'reversal_entry_id' => $entry?->id];
        });
    }

    public function needsApproval(string $type): bool
    {
        return $this->settings->secondApproverRequired($type);
    }

    /** May this user post a draft of this kind in one step? Then "post" is the only permission it takes. */
    public function mayPostDirectly(string $type, User $user): bool
    {
        return ! $this->needsApproval($type) && $user->can(self::DOCUMENTS[$type]['permission'].'.post');
    }

    public function canApprove(Model $doc, User $user): bool
    {
        return ! $this->needsApproval(self::typeOf($doc)) || ! in_array($user->id, [$doc->created_by, $doc->updated_by], false);
    }

    /** The DOCUMENTS key of a document (also its approvals setting), or null for another model. */
    public static function typeOf(Model $doc): ?string
    {
        foreach (self::DOCUMENTS as $type => $d) {
            if ($doc instanceof $d['model']) {
                return $type;
            }
        }

        return null;
    }

    public static function poster(Model $doc): DocumentPoster
    {
        foreach (self::DOCUMENTS as $config) {
            if ($doc instanceof $config['model']) {
                return app($config['poster']);
            }
        }
        throw new \LogicException($doc::class.' has no poster.');
    }

    /** Lock the document, check its state is still the expected one, and store the result of $do. */
    private function change(Model $doc, array $from, string $event, callable $do): void
    {
        DB::transaction(function () use ($doc, $from, $event, $do) {
            $fresh = $doc->newQuery()->lockForUpdate()->findOrFail($doc->getKey());
            if (! in_array($fresh->doc_status, $from, true)) {
                throw new AccountingException("{$fresh->documentLabel()} is {$fresh->doc_status}, so it can't be {$event}.");
            }
            $fresh->fill($do($fresh))->save();
            $this->poster($fresh)->saved($fresh);
            $doc->setRawAttributes($fresh->refresh()->getAttributes(), true)->unsetRelations();
            activity()->performedOn($fresh)->event($event)->withProperties(['reason' => $fresh->status_reason])->log("{$fresh->documentLabel()} {$event}");
        }, 3);
    }
}
