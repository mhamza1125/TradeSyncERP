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
use Carbon\CarbonImmutable;

/**
 * Attendance from a time machine's file: the "attlog.dat" of a ZKTeco device (number, date and time, tab-separated),
 * or a CSV with a number column and either one date-and-time column or a date and a time column.
 * The first punch of a day is the time in, the last one the time out. Days entered by hand always win.
 */
class AttendanceImport
{
    private const MAX_DAYS = 62;

    public function __construct(
        private readonly AttendanceService $attendance, private readonly LeaveService $leaves, private readonly PayrollRules $rules,
        private readonly WorkCalendar $calendar, private readonly PayrollLock $lock, private readonly AccountingSettings $settings,
    ) {}

    /** @return array{punches: array<string, list<string>>, from: string, to: string, unread: int} "Y-m-d H:i" by machine number */
    public function read(string $path): array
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
        if ($punches === []) {
            throw new AccountingException('No attendance was found in this file. It needs one line per punch, with the employee\'s number on the machine, the date and the time. Save an Excel file as CSV first.');
        }
        $all = array_merge(...array_values($punches));
        ksort($punches, SORT_NATURAL);

        return ['punches' => $punches, 'from' => substr(min($all), 0, 10), 'to' => substr(max($all), 0, 10), 'unread' => $unread];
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
     * @param  array<string, list<string>>  $punches  by machine number
     * @param  array<string, int|null>  $people  employee id by machine number; null leaves them out
     * @return array{saved: int, absent: int, skipped: array<string, int>}
     */
    public function save(array $punches, array $people, string $from, string $to, bool $markAbsent, User $by): array
    {
        $today = $this->settings->today();
        $to = min($to, $today);
        if ($from > $to || count($dates = WorkCalendar::dates($from, $to)) > self::MAX_DAYS) {
            throw new AccountingException('Choose at most '.self::MAX_DAYS.' days, up to today.');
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

        $days = [];
        $dayOff = [];
        foreach ($people as $code => $id) {
            if (! $employees->has($id)) {
                continue;
            }
            $rules = $this->rules->for($employees[$id]);
            $shift = (int) $rules['shift_id'] ? Shift::query()->find((int) $rules['shift_id']) : null;
            $night = $shift && $shift->end_time <= $shift->start_time; // leaving in the morning belongs to the day before
            foreach ($punches[$code] ?? [] as $at) {
                $time = CarbonImmutable::parse($at);
                $days[$id][$night ? $time->subHours(12)->toDateString() : $time->toDateString()][] = $at;
            }
            foreach ($dates as $date) {
                $dayOff[$id][$date] = $this->calendar->dayOff($rules, $date) !== null;
            }
        }

        $result = ['saved' => 0, 'absent' => 0, 'skipped' => []];
        foreach ($dates as $date) {
            $rows = [];
            foreach ($employees as $id => $employee) {
                $times = $days[$id][$date] ?? [];
                $absent = $times === [] && $markAbsent && $date < $today && ! $dayOff[$id][$date];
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
                sort($times);
                $rows[$id] = $absent ? ['status' => 'Absent'] : ['status' => $onLeave ? 'Half day' : 'Present', 'time_in' => substr($times[0], 11), 'time_out' => count($times) > 1 ? substr(end($times), 11) : null];
                $result[$absent ? 'absent' : 'saved']++;
            }
            if ($rows) {
                $this->attendance->saveDay($date, $rows, $by, 'device');
            }
        }

        return $result;
    }
}
