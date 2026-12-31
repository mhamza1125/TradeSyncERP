<?php

namespace App\Models;

use App\Exceptions\AccountingException;
use App\Services\Accounting\AccountingSettings;
use App\Services\Payroll\PayrollLock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Employee extends Model
{
    use LogsActivity, SoftDeletes;

    protected $fillable = [
        'employee_name',
        'father_name',
        'department',
        'designation',
        'employee_type',
        'phone',
        'nic',
        'dob',
        'gender',
        'marital_status',
        'emergency_contact',
        'address',
        'city',
        'country',
        'postal_code',
        'joining_date',
        'leaving_date',
        'department_id',
        'designation_id',
        'status',
        'attendance_code',
        'remarks',
    ];

    const TYPE_CONTRACTUAL = 'CONTRACTUAL';

    const TYPE_PERMANENT = 'PERMANENT';

    const TYPES = [self::TYPE_CONTRACTUAL, self::TYPE_PERMANENT];

    protected $casts = [
        'dob' => 'date',
        'joining_date' => 'date',
        'leaving_date' => 'date',
        'status' => 'boolean',
    ];

    /**
     * Columns of the old employee record, kept but no longer used. "basic_salary" was the figure payroll used and became
     * the first dated salary; "salary" was typed but never used anywhere (docs/DECISIONS.md, H1).
     */
    protected $hidden = ['basic_salary', 'salary'];

    protected static function booted(): void
    {
        // The lists are the source; the text is a copy for older pages and prints. Text alone still finds or adds its list entry.
        static::saving(function (self $employee) {
            foreach (['department' => Department::class, 'designation' => Designation::class] as $text => $list) {
                if ($employee->isDirty("{$text}_id")) {
                    $employee->{$text} = $employee->{"{$text}_id"} ? $list::query()->findOrFail($employee->{"{$text}_id"})->name : '';
                } elseif ($employee->isDirty($text) && trim((string) $employee->{$text}) !== '') {
                    $employee->{"{$text}_id"} = $list::query()->firstOrCreate(['name' => trim($employee->{$text})])->id;
                }
                $employee->{$text} ??= ''; // the old columns don't accept NULL
            }
        });
        static::updating(function (self $employee) {
            foreach (['joining_date', 'leaving_date'] as $field) {
                if ($employee->isDirty($field)) {
                    $employee->checkPaidMonths($field);
                }
            }
        });
        static::deleting(function (self $employee) {
            if (! $employee->isForceDeleting() && ($employee->payrollLines()->exists() || $employee->loans()->exists() || JournalLine::query()->where(['party_type' => 'employee', 'party_id' => $employee->id])->exists())) {
                throw new AccountingException("{$employee->employee_name} has payroll or loan records, so they can't be deleted. Enter a leaving date instead.");
            }
        });
    }

    /** Pay and loan recovery follow these dates, so they can't change for a month whose payroll is approved or posted. */
    private function checkPaidMonths(string $field): void
    {
        [$old, $new] = [$this->getOriginal($field)?->toDateString(), $this->{$field}?->toDateString()];
        if ($old === $new) {
            return;
        }
        $dates = array_filter([$old, $new]);
        $nextDay = fn (string $date) => CarbonImmutable::parse($date)->addDay()->format('Y-m');
        [$from, $to] = $field === 'joining_date'
            ? [count($dates) === 2 ? substr(min($dates), 0, 7) : '0000-01', CarbonImmutable::parse(max($dates))->subDay()->format('Y-m')]
            : [$nextDay(min($dates)), count($dates) === 2 ? substr(max($dates), 0, 7) : null];
        if ($to === null || $from <= $to) {
            app(PayrollLock::class)->check([$this->id], $from, $to);
        }
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function salaryRunLines()
    {
        return $this->hasMany(SalaryRunLine::class);
    }

    public function salaries(): HasMany
    {
        return $this->hasMany(EmployeeSalary::class)->orderByDesc('effective_from');
    }

    /** The salary in force today. */
    public function currentSalary(): HasOne
    {
        return $this->hasOne(EmployeeSalary::class)->ofMany(['effective_from' => 'max'], fn ($q) => $q->where('effective_from', '<=', app(AccountingSettings::class)->today()));
    }

    /** Today's basic salary for lists and prints, or null when this user may not see salaries (or none is entered). */
    public function visibleBasic(): ?string
    {
        return auth()->user()?->can('salary-figures.view') ? $this->currentSalary?->basic : null;
    }

    public function salaryOn(string $date): ?EmployeeSalary
    {
        return $this->salaries()->where('effective_from', '<=', $date)->first();
    }

    /** Loans and salary advances. */
    public function loans(): HasMany
    {
        return $this->hasMany(EmployeeLoan::class);
    }

    public function payrollLines(): HasMany
    {
        return $this->hasMany(PayrollLine::class);
    }

    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class)->orderByDesc('from_date');
    }

    /** Employed on at least one day between two dates. An inactive employee without a leaving date is not counted. */
    public function scopeEmployedBetween($query, string $from, string $to)
    {
        return $query->where(fn ($q) => $q->whereNull('joining_date')->orWhere('joining_date', '<=', $to))
            ->where(fn ($q) => $q->where('leaving_date', '>=', $from)->orWhere(fn ($q) => $q->whereNull('leaving_date')->where('status', true)));
    }

    public function employedOn(string $date): bool
    {
        return ($this->joining_date === null || $this->joining_date->toDateString() <= $date)
            && ($this->leaving_date !== null ? $this->leaving_date->toDateString() >= $date : (bool) $this->status);
    }

    public function inspections()
    {
        return $this->belongsToMany(Inspection::class, 'employee_inspection');
    }

    public function attachments()
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }
}
