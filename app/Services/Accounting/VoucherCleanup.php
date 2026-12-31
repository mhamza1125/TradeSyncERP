<?php

namespace App\Services\Accounting;

use App\Exceptions\AccountingException;
use App\Models\Attachment;
use App\Models\EmployeeLoan;
use App\Models\LoanRepayment;
use App\Models\PayrollComponent;
use App\Models\PayrollPayment;
use App\Models\Settlement;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Support\Facades\DB;

/**
 * TEMPORARY, for the testing phase: removes vouchers with their journals. Off unless an administrator switches it on in
 * the accounting settings, and then for 30 days. Real books are corrected by a reversal (docs/FINANCE_RULES.md).
 * To take it out: this class, PostingService::erase(), vouchers.delete-selected and the setting "voucher_cleanup_until".
 */
class VoucherCleanup
{
    public const DAYS = 30;

    public function __construct(private readonly AccountingSettings $settings, private readonly DocumentWorkflow $workflow, private readonly PostingService $posting) {}

    public function until(): ?string
    {
        $until = $this->settings->get('voucher_cleanup_until');

        return $until && $until >= $this->settings->today() ? $until : null;
    }

    public function allowedFor(User $user): bool
    {
        return $this->until() !== null && $user->hasRole('Admin');
    }

    public function delete(Voucher $voucher, User $by): void
    {
        $files = DB::transaction(function () use ($voucher, $by) {
            $voucher = Voucher::query()->lockForUpdate()->findOrFail($voucher->id);
            if ($voucher->legacy_ref !== null) {
                throw new AccountingException('It was converted from the old books, and the conversion would bring it back.');
            }
            if ($voucher->isPosted()) {
                // The reversal refuses whatever would leave something else wrong, and updates the invoices or bills it settled.
                $this->workflow->reverse($voucher, $by, $voucher->voucher_date->toDateString(), 'Deleted during testing');
                $voucher->refresh();
            }
            $entries = array_filter([$voucher->reversal_entry_id, $voucher->journal_entry_id]);
            $this->deleteSource($voucher);
            $files = $voucher->attachments()->get();
            Attachment::query()->whereKey($files->modelKeys())->delete();
            DB::table('vouchers')->where('id', $voucher->id)->delete(); // past the model's guard; its lines go with it
            $this->posting->erase($entries);
            activity()->causedBy($by)->event('deleted')->withProperties(['old' => ['number' => $voucher->number, 'type' => $voucher->type, 'date' => $voucher->voucher_date->toDateString()]])->log("{$voucher->number} deleted during testing");

            return $files;
        }, 3);
        $files->each->deleteFiles();
    }

    /** The receipt, payment or loan that made the voucher is nothing without it. */
    private function deleteSource(Voucher $voucher): void
    {
        Settlement::query()->where('voucher_id', $voucher->id)->delete();
        PayrollPayment::query()->where('voucher_id', $voucher->id)->delete();
        LoanRepayment::query()->where('voucher_id', $voucher->id)->delete();
        if ($loan = EmployeeLoan::query()->where('voucher_id', $voucher->id)->first()) {
            if (LoanRepayment::query()->where('employee_loan_id', $loan->id)->exists()) {
                throw new AccountingException("Delete the repayment vouchers of {$loan->number} first.");
            }
            if (PayrollComponent::query()->where('employee_loan_id', $loan->id)->exists()) {
                throw new AccountingException("{$loan->number} is used in a payroll.");
            }
            $loan->delete();
        }
    }
}
