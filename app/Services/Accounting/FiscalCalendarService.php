<?php

namespace App\Services\Accounting;

use App\Exceptions\AccountingException;
use App\Models\FiscalPeriod;
use App\Models\FiscalYear;
use App\Models\JournalEntry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Financial years and their monthly periods. The start month is a setting (1 July by default). */
class FiscalCalendarService
{
    public function __construct(private readonly AccountingSettings $settings) {}

    /** Move the start of the financial year. Only while the books are empty: years with entries can't be cut differently. */
    public function changeStartMonth(int $month): void
    {
        if ((string) $month === $this->settings->get('year_start_month')) {
            return;
        }
        if (JournalEntry::query()->exists()) {
            throw new AccountingException('The start month can\'t change once anything is posted.');
        }
        DB::transaction(function () use ($month) {
            FiscalPeriod::query()->delete();
            FiscalYear::query()->delete();
            $this->settings->set('year_start_month', (string) $month);
            $this->ensureYearFor($this->settings->today());
        });
    }

    /** Create the financial year containing $date, with its 12 months, if it doesn't exist. */
    public function ensureYearFor(string $date): FiscalYear
    {
        $day = CarbonImmutable::parse($date);
        $existing = FiscalYear::query()->where('start_date', '<=', $date)->where('end_date', '>=', $date)->first();
        if ($existing) {
            return $existing;
        }
        $month = (int) $this->settings->get('year_start_month');
        $start = $day->setDate($day->month >= $month ? $day->year : $day->year - 1, $month, 1)->startOfDay();
        $end = $start->addYear()->subDay();
        if (FiscalYear::query()->where('start_date', '<=', $end->toDateString())->where('end_date', '>=', $start->toDateString())->exists()) {
            throw new AccountingException('This financial year would overlap an existing one.');
        }

        return DB::transaction(function () use ($start, $end) {
            $year = FiscalYear::create([
                'name' => $start->month === 1 ? (string) $start->year : $start->year.'-'.$end->format('y'),
                'start_date' => $start->toDateString(), 'end_date' => $end->toDateString(), 'status' => 'Open',
            ]);
            for ($i = 0; $i < 12; $i++) {
                $from = $start->addMonths($i);
                $year->periods()->create(['name' => $from->format('M Y'), 'start_date' => $from->toDateString(),
                    'end_date' => $from->endOfMonth()->toDateString(), 'status' => 'Open']);
            }

            return $year;
        });
    }

    public function periodFor(string $date, bool $lock = false): FiscalPeriod
    {
        return FiscalPeriod::query()->where('start_date', '<=', $date)->where('end_date', '>=', $date)
            ->when($lock, fn ($q) => $q->sharedLock())->first()
            ?? throw new AccountingException('No financial year covers '.date('d M Y', strtotime($date)).'. Create it under Accounting → Financial years.');
    }

    /** First day of the financial year containing $date (whether or not the year has been created). */
    public function yearStart(string $date): string
    {
        $day = CarbonImmutable::parse($date);
        $month = (int) $this->settings->get('year_start_month');

        return $day->setDate($day->month >= $month ? $day->year : $day->year - 1, $month, 1)->toDateString();
    }
}
