<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Departments, designations, dated salaries, shifts, holidays, leave, payroll rules and attendance.
 * The old text and salary columns on employees keep their values.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['departments', 'designations'] as $list) {
            Schema::create($list, function (Blueprint $table) {
                $table->id();
                $table->string('name')->unique();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }
        Schema::table('employees', function (Blueprint $table) {
            $table->foreignId('department_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('designation_id')->nullable()->constrained()->restrictOnDelete();
            $table->date('leaving_date')->nullable();
        });
        Schema::create('employee_salaries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->date('effective_from');
            $table->decimal('basic', 15, 2);
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['employee_id', 'effective_from']);
        });
        Schema::create('employee_salary_allowances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_salary_id')->constrained()->cascadeOnDelete();
            $table->foreignId('allowance_type_id')->constrained()->restrictOnDelete();
            $table->enum('kind', ['fixed', 'percent'])->default('fixed');
            $table->decimal('value', 15, 2);
            $table->timestamps();
            $table->unique(['employee_salary_id', 'allowance_type_id'], 'salary_allowance_unique');
        });
        Schema::create('shifts', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->time('start_time');
            $table->time('end_time');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->date('holiday_date')->unique();
            $table->string('name', 100);
            $table->timestamps();
        });
        Schema::create('leave_types', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->boolean('is_paid')->default(true);
            $table->decimal('yearly_days', 5, 1)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('leave_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->foreignId('leave_type_id')->constrained()->restrictOnDelete();
            $table->date('from_date');
            $table->date('to_date');
            $table->boolean('half_day')->default(false);
            $table->decimal('days', 5, 1);
            $table->string('reason', 500)->nullable();
            $table->enum('status', ['Pending', 'Approved', 'Rejected', 'Cancelled'])->default('Pending')->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->timestamps();
            $table->index(['employee_id', 'from_date']);
        });
        Schema::create('leave_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->foreignId('leave_type_id')->constrained()->restrictOnDelete();
            $table->date('year_start');
            $table->decimal('days', 5, 1);
            $table->string('reason', 500);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['employee_id', 'year_start']);
        });
        Schema::create('payroll_rules', function (Blueprint $table) {
            $table->id();
            $table->enum('scope', ['company', 'department', 'employee']);
            $table->unsignedBigInteger('scope_id')->default(0)->comment('0 for the company');
            $table->string('rule', 50);
            $table->string('value', 100);
            $table->timestamps();
            $table->unique(['scope', 'scope_id', 'rule']);
        });
        Schema::create('attendance_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->date('work_date')->index();
            $table->enum('status', ['Present', 'Half day', 'Absent', 'Off', 'Holiday']);
            $table->time('time_in')->nullable();
            $table->time('time_out')->nullable();
            $table->unsignedInteger('late_minutes')->default(0);
            $table->unsignedInteger('overtime_minutes')->default(0);
            // "manual" now; a device import will use its own source in the same table.
            $table->string('source', 20)->default('manual');
            $table->string('note', 500)->nullable();
            $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['employee_id', 'work_date']);
        });
        Schema::create('attendance_summaries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->char('month', 7)->index();
            $table->decimal('present_days', 4, 1)->default(0);
            $table->decimal('absent_days', 4, 1)->default(0);
            $table->unsignedInteger('late_minutes')->default(0);
            $table->unsignedSmallInteger('late_count')->default(0);
            $table->unsignedInteger('overtime_minutes')->default(0);
            $table->string('source', 20)->default('manual');
            $table->string('note', 500)->nullable();
            $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['employee_id', 'month']);
        });

        $this->convert();
    }

    /** One list entry per distinct text, and the basic salary (the figure payroll has always used) as the first dated salary. */
    private function convert(): void
    {
        $now = now();
        foreach (['department' => 'departments', 'designation' => 'designations'] as $column => $list) {
            foreach (DB::table('employees')->whereNotNull($column)->distinct()->pluck($column) as $text) {
                $name = trim((string) $text);
                if ($name === '') {
                    continue;
                }
                // The database compares names without regard to capitals, so "QC" and "qc" become one entry; employees keep their text.
                $id = DB::table($list)->where('name', $name)->value('id')
                    ?? DB::table($list)->insertGetId(['name' => $name, 'created_at' => $now, 'updated_at' => $now]);
                DB::table('employees')->where($column, $text)->update(["{$column}_id" => $id]);
            }
        }
        foreach (DB::table('employees')->where('basic_salary', '>', 0)->get(['id', 'joining_date', 'basic_salary']) as $e) {
            DB::table('employee_salaries')->insert(['employee_id' => $e->id, 'effective_from' => $e->joining_date ?? '2000-01-01', 'basic' => $e->basic_salary,
                'note' => 'Basic salary from the old employee record', 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        foreach (['attendance_summaries', 'attendance_records', 'payroll_rules', 'leave_adjustments', 'leave_requests', 'leave_types', 'holidays', 'shifts',
            'employee_salary_allowances', 'employee_salaries'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('employees', function (Blueprint $table) {
            $table->dropConstrainedForeignId('department_id');
            $table->dropConstrainedForeignId('designation_id');
            $table->dropColumn('leaving_date');
        });
        Schema::dropIfExists('designations');
        Schema::dropIfExists('departments');
    }
};
