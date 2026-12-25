<?php

namespace App\Services\Hr;

use App\Models\Holiday;
use Carbon\CarbonImmutable;

/** Weekly off days and holidays. */
class WorkCalendar
{
    /** @var array<string, string>|null date => name */
    private ?array $holidays = null;

    /** @param array<string, string> $rules @return 'Holiday'|'Off'|null null on a working day */
    public function dayOff(array $rules, string $date): ?string
    {
        if ($this->holiday($date) !== null) {
            return 'Holiday';
        }
        $weekday = (string) CarbonImmutable::parse($date)->dayOfWeek;

        return in_array($weekday, explode(',', $rules['weekly_off']), true) ? 'Off' : null;
    }

    public function holiday(string $date): ?string
    {
        $this->holidays ??= Holiday::query()->get()->mapWithKeys(fn ($h) => [$h->holiday_date->toDateString() => $h->name])->all();

        return $this->holidays[$date] ?? null;
    }

    /** @return list<string> */
    public function workingDates(array $rules, string $from, string $to): array
    {
        return array_values(array_filter(self::dates($from, $to), fn ($d) => $this->dayOff($rules, $d) === null));
    }

    /** @return list<string> */
    public static function dates(string $from, string $to): array
    {
        $dates = [];
        for ($d = CarbonImmutable::parse($from); $d->toDateString() <= $to; $d = $d->addDay()) {
            $dates[] = $d->toDateString();
        }

        return $dates;
    }

    /** @return array{0: string, 1: string} first and last day of "YYYY-MM" */
    public static function monthDates(string $month): array
    {
        $first = CarbonImmutable::parse("{$month}-01");

        return [$first->toDateString(), $first->endOfMonth()->toDateString()];
    }
}
