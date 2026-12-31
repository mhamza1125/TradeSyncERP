<?php

namespace App\Services\Hr;

use App\Exceptions\AccountingException;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSummary;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\User;
use App\Services\Accounting\AccountingSettings;
use App\Services\Payroll\PayrollLock;
use App\Support\AccessReader;
use Carbon\CarbonImmutable;

/**
 * Attendance from a time machine: the att2000.mdb of the ZKTeco attendance software, the "attlog.dat" of the device
 * itself (number, date and time, tab-separated), or a CSV with a number column and either one date-and-time column or a
 * date and a time column. The first punch of a day is the time in, the last one the time out. Days entered by hand always win.
 */
class AttendanceImport
{
    private const MAX_DAYS = 62;

    /** Punches closer together than this are one person pressing twice, not coming and going. */
    private const SAME_PUNCH_MINUTES = 60;

    public function __construct(
        private readonly AttendanceService $attendance, private readonly LeaveService $leaves, private readonly PayrollRules $rules,
        private readonly WorkCalendar $calendar, private readonly PayrollLock $lock, private readonly AccountingSettings $settings,
    ) {}

    /** @return array{punches: array<string, list<string>>, names: array<string, string>, from: string, to: string, unread: int} "Y-m-d H:i" and the name on the machine, by machine number */
    public function read(string $path): array
    {
        [$punches, $names, $unread] = AccessReader::accepts($path) ? $this->fromAccess($path) : $this->fromText($path);
        if ($punches === []) {
            throw new AccountingException('No attendance was found in this file. It needs one line per punch, with the employee\'s number on the machine, the date and the time. Save an Excel file as CSV first.');
        }
        $all = array_merge(...array_values($punches));
        ksort($punches, SORT_NATURAL);

        return ['punches' => $punches, 'names' => $names, 'from' => substr(min($all), 0, 10), 'to' => substr(max($all), 0, 10), 'unread' => $unread];
    }

    /** Only numbers, names and punches are read: the same file also holds fingerprints and passwords. */
    private function fromAccess(string $path): array
    {
        $reader = new AccessReader($path);
        [$codes, $names, $punches] = [[], [], []];
        foreach ($reader->rows('USERINFO', ['USERID', 'Badgenumber', 'Name']) as $user) {
            $code = ltrim(trim((string) $user['Badgenumber']), '0');
            $codes[$user['USERID']] = $code;
            $names[$code] = trim((string) $user['Name']);
        }
        $unread = 0;
        foreach ($reader->rows('CHECKINOUT', ['USERID', 'CHECKTIME']) as $punch) {
            $code = $codes[$punch['USERID']] ?? '';
            if ($code === '' || $punch['CHECKTIME'] === null) {
                $unread++;
            } else {
                $punches[$code][] = substr($punch['CHECKTIME'], 0, 16);
            }
        }

        return [$punches, $names, $unread];
    }

    private function fromText(string $path): array
    {
        [$punches, $unread, $codeColumn] = [[], 0, 0];
        $file = fopen($path, 'r') ?: throw new AccountingException('The file can\'t be read.');
        while (($line = fgets($file)) !== false) {
            $line = trim(str_replace(["\xEF\xBB\xBF", "\0"], '', $line), "\r\n ");
            if (trim($line) === '') {
                continue;
            }
            $separator = collect(["\t", ',', ';'])->first(fn ($s) => str_contains($line, $s));
            $cells = array_map('trim', $separator ? str_getcsv($line, $separator, '"', '') : preg_split('/\s+/', $line));
            $at = $this->time(implode(' ', $cells));
            if ($at === null) {
                // A heading may say which column holds the number.
                $heading = array_key_first(array_filter($cells, fn ($c) => preg_match('/^(ac[- ]?no\.?|user ?id|pin|badge.*|enroll.*|emp.*(no|id|code)\.?|id|no\.?)$/i', $c)));
                if ($punches === [] && $heading !== null) {
                    $codeColumn = $heading;
                } else {
                    $unread++;
                }

                continue;
            }
            $code = ltrim($cells[$codeColumn] ?? '', '0');
            if ($code === '' || strlen($code) > 30 || $this->time($code)) {
                $unread++;

                continue;
            }
            $punches[$code][] = $at;
        }
        fclose($file);

        return [$punches, [], $unread];
    }

    /** Year first, or day first as written in Pakistan. */
    private function time(string $text): ?string
    {
        if (preg_match('~\b(\d{4})[-/.](\d{1,2})[-/.](\d{1,2})[ T,]+(\d{1,2}):(\d{2})(?::\d{2})?(?:\s*([AP]M))?~i', $text, $m)) {
            [, $y, $mo, $d, $h, $i] = $m;
        } elseif (preg_match('~\b(\d{1,2})[-/.](\d{1,2})[-/.](\d{4})[ T,]+(\d{1,2}):(\d{2})(?::\d{2})?(?:\s*([AP]M))?~i', $text, $m)) {
            [, $d, $mo, $y, $h, $i] = $m;
        } else {
            return null;
        }
        $half = strtoupper($m[6] ?? '');
        $h = $half === '' ? (int) $h : (int) $h % 12 + ($half === 'PM' ? 12 : 0);

        return checkdate((int) $mo, (int) $d, (int) $y) && $h < 24 && (int) $i < 60 ? sprintf('%04d-%02d-%02d %02d:%02d', $y, $mo, $d, $h, $i) : null;
    }

    /**
     * What saving would do in a period, to check before it is saved.
     *
     * @param  array<string, list<string>>  $punches
     * @param  array<string, int>  $people  employee id by machine number, where known
     * @return array{people: array<string, array{days: int, single: int, missing: int}>, closed: list<string>}
     */
    public function summary(array $punches, array $people, string $from, string $to): array
    {
        $dates = WorkCalendar::dates($from, min($to, $this->settings->today()));
        $employees = Employee::query()->findMany($people)->keyBy('id');
        $open = $this->openDates($punches);
        [$result, $closed] = [[], []];
        foreach ($punches as $code => $times) {
            $employee = $employees[$people[$code] ?? 0] ?? null;
            $rules = $employee ? $this->rules->for($employee) : $this->rules->merged();
            $days = array_intersect_key($this->byDay($times, $shift = $this->shift($rules)), array_flip($dates));
            $missing = array_filter($dates, fn ($d) => ! isset($days[$d]) && $this->shouldWork($d, $rules, $open) && (! $employee || $employee->employedOn($d)));
            $result[$code] = ['days' => count($days), 'single' => count(array_filter($days, fn ($t) => in_array(null, $this->inAndOut($t, $shift), true))), 'missing' => count($missing)];
        }
        foreach ($dates as $date) {
            if (! isset($open[$date]) && $date < $this->settings->today() && $this->calendar->dayOff($this->rules->merged(), $date) === null) {
                $closed[] = $date;
            }
        }

        return ['people' => $result, 'closed' => $closed];
    }

    /** Days on which anybody punched. On the others the company was closed or the machine was off, so nobody was absent. */
    private function openDates(array $punches): array
    {
        $open = [];
        foreach ($punches as $times) {
            foreach ($times as $at) {
                $open[substr($at, 0, 10)] = true;
            }
        }

        return $open;
    }

    private function shouldWork(string $date, array $rules, array $open): bool
    {
        return isset($open[$date]) && $date < $this->settings->today() && $this->calendar->dayOff($rules, $date) === null;
    }

    private function shift(array $rules): ?Shift
    {
        return (int) $rules['shift_id'] ? Shift::query()->find((int) $rules['shift_id']) : null;
    }

    /** @return array<string, list<string>> punches by working day; leaving a night shift in the morning belongs to the day before */
    private function byDay(array $times, ?Shift $shift): array
    {
        $night = $shift && $shift->end_time <= $shift->start_time;
        $days = [];
        foreach ($times as $at) {
            $days[$night ? CarbonImmutable::parse($at)->subHours(12)->toDateString() : substr($at, 0, 10)][] = $at;
        }

        return $days;
    }

    /**
     * Time in and time out of a day. With only one punch, the half of the shift it falls in says which one is missing:
     * someone who only punched on leaving was not late by the whole day.
     *
     * @return array{0: ?string, 1: ?string}
     */
    private function inAndOut(array $times, ?Shift $shift): array
    {
        [$first, $last] = [CarbonImmutable::parse(min($times)), CarbonImmutable::parse(max($times))];
        if ($first->diffInMinutes($last) >= self::SAME_PUNCH_MINUTES) {
            return [$first->format('H:i'), $last->format('H:i')];
        }
        $start = CarbonImmutable::parse($first->toDateString().' '.($shift->start_time ?? '09:00'));
        $end = CarbonImmutable::parse($first->toDateString().' '.($shift->end_time ?? '17:00'));
        if ($end <= $start) { // a night shift: the punch may be from the evening it started or the morning after
            $first->hour < 12 ? $start = $start->subDay() : $end = $end->addDay();
        }

        return $first < $start->addMinutes(intdiv((int) $start->diffInMinutes($end), 2)) ? [$first->format('H:i'), null] : [null, $last->format('H:i')];
    }

    /**
     * @param  array<string, list<string>>  $punches  by machine number
     * @param  array<string, int|null>  $people  employee id by machine number; null leaves them out
     * @return array{saved: int, single: int, absent: int, skipped: array<string, int>}
     */
    public function save(array $punches, array $people, string $from, string $to, bool $markAbsent, User $by): array
    {
        $today = $this->settings->today();
        $to = min($to, $today);
        if ($from > $to || count($dates = WorkCalendar::dates($from, $to)) > self::MAX_DAYS) {
            throw new AccountingException('Choose a period of at most '.self::MAX_DAYS.' days, not in the future.');
        }
        $people = array_filter($people);
        if (count($people) !== count(array_unique($people))) {
            throw new AccountingException('The same employee is chosen for two machine numbers.');
        }
        $employees = Employee::query()->findMany($people)->keyBy('id');
        if ($employees->isEmpty()) {
            throw new AccountingException('Choose the employee of at least one machine number.');
        }
        foreach ($people as $code => $id) {
            if ($employees->has($id) && $employees[$id]->attendance_code !== (string) $code) {
                Employee::query()->where('attendance_code', (string) $code)->whereKeyNot($id)->update(['attendance_code' => null]);
                $employees[$id]->update(['attendance_code' => (string) $code]);
            }
        }

        $ids = $employees->modelKeys();
        $leave = $this->leaves->approved($ids, $from, $to);
        $existing = AttendanceRecord::query()->whereIn('employee_id', $ids)->whereBetween('work_date', [$from, $to])->get()->mapWithKeys(fn ($r) => ["{$r->employee_id}:{$r->work_date->toDateString()}" => $r->source]);
        $months = array_unique(array_map(fn ($d) => substr($d, 0, 7), $dates));
        $summaries = AttendanceSummary::query()->whereIn('employee_id', $ids)->whereIn('month', $months)->get()->mapWithKeys(fn ($s) => ["{$s->employee_id}:{$s->month}" => true]);
        $locked = collect($months)->mapWithKeys(fn ($m) => [$m => $this->lock->locked($ids, $m)]);

        $open = $this->openDates($punches);
        [$days, $rules, $shifts] = [[], [], []];
        foreach ($people as $code => $id) {
            if ($employees->has($id)) {
                $rules[$id] = $this->rules->for($employees[$id]);
                $shifts[$id] = $this->shift($rules[$id]);
                $days[$id] = $this->byDay($punches[$code] ?? [], $shifts[$id]);
            }
        }

        $result = ['saved' => 0, 'single' => 0, 'absent' => 0, 'skipped' => []];
        foreach ($dates as $date) {
            $rows = [];
            foreach ($employees as $id => $employee) {
                $times = $days[$id][$date] ?? [];
                $absent = $times === [] && $markAbsent && $this->shouldWork($date, $rules[$id], $open);
                if (($times === [] && ! $absent) || ! $employee->employedOn($date)) {
                    continue;
                }
                $onLeave = $leave[$id][$date]['days'] ?? null;
                $why = match (true) {
                    isset($locked[substr($date, 0, 7)][$id]) => 'in an approved payroll',
                    isset($summaries["{$id}:".substr($date, 0, 7)]) => 'entered as a monthly summary',
                    ($existing["{$id}:{$date}"] ?? 'device') !== 'device' => 'entered by hand',
                    $onLeave === '1.0' => $absent ? null : 'on approved leave',
                    default => false,
                };
                if ($why !== false) {
                    if ($why) {
                        $result['skipped'][$why] = ($result['skipped'][$why] ?? 0) + 1;
                    }

                    continue;
                }
                if ($absent) {
                    $rows[$id] = ['status' => 'Absent'];
                } else {
                    [$in, $out] = $this->inAndOut($times, $shifts[$id]);
                    $single = $in === null || $out === null;
                    $rows[$id] = ['status' => $onLeave ? 'Half day' : 'Present', 'time_in' => $in, 'time_out' => $out, 'note' => $single ? 'Only one punch: no time '.($in === null ? 'in' : 'out') : null];
                    $result['single'] += $single ? 1 : 0;
                }
                $result[$absent ? 'absent' : 'saved']++;
            }
            if ($rows) {
                $this->attendance->saveDay($date, $rows, $by, 'device');
            }
        }

        return $result;
    }
}
