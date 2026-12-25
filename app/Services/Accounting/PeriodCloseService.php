<?php

namespace App\Services\Accounting;

use App\Exceptions\AccountingException;
use App\Models\FiscalPeriod;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Locks and reopens months. */
class PeriodCloseService
{
    public function lock(FiscalPeriod $period, User $by): void
    {
        DB::transaction(function () use ($period, $by) {
            // Waits for postings already running in this month (they hold a shared lock on the row).
            $fresh = FiscalPeriod::query()->lockForUpdate()->findOrFail($period->id);
            if ($fresh->isLocked()) {
                throw new AccountingException("{$fresh->name} is already locked.");
            }
            $fresh->update(['status' => 'Locked', 'locked_by' => $by->id, 'locked_at' => now(), 'reopen_reason' => null]);
        });
    }

    public function reopen(FiscalPeriod $period, User $by, string $reason): void
    {
        DB::transaction(function () use ($period, $reason) {
            $fresh = FiscalPeriod::query()->with('year')->lockForUpdate()->findOrFail($period->id);
            if ($fresh->year->isClosed()) {
                throw new AccountingException("The financial year {$fresh->year->name} is closed. Reopen the year first.");
            }
            if (! $fresh->isLocked()) {
                throw new AccountingException("{$fresh->name} is not locked.");
            }
            $fresh->update(['status' => 'Open', 'locked_by' => null, 'locked_at' => null, 'reopen_reason' => $reason]);
        });
    }
}
