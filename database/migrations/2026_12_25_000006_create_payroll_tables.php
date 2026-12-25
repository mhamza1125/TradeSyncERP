<?php

use App\Support\WorkflowColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Payroll (docs/POSTING_MAP.md, section 4). The old salary_runs tables stay as they are. */
return new class extends Migration
{
    public function up(): void
    {
        // Loans and salary advances work the same way: money paid by voucher, recovered from salaries.
        Schema::create('employee_loans', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->unique();
            $table->string('kind', 10); // loan, advance
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->date('loan_date');
            $table->decimal('amount', 15, 2);
            $table->decimal('installment', 15, 2);
            $table->string('first_month', 7);
            $table->string('reason', 500)->nullable();
            $table->boolean('is_opening')->default(false); // owed before the new books began: no cash moves
            $table->foreignId('account_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('voucher_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['employee_id', 'kind']);
        });

        Schema::create('loan_installments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_loan_id')->constrained()->cascadeOnDelete();
            $table->string('month', 7);
            $table->decimal('amount', 15, 2);
            $table->string('skip_reason', 500)->nullable(); // set = skipped, and moved to the end of the schedule
            $table->foreignId('skipped_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['employee_loan_id', 'month']);
        });

        Schema::create('loan_repayments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_loan_id')->constrained()->restrictOnDelete();
            $table->string('kind', 10); // repayment, write_off
            $table->date('repay_date');
            $table->decimal('amount', 15, 2);
            $table->string('reason', 500)->nullable();
            $table->foreignId('voucher_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('payroll_runs', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->unique();
            $table->string('month', 7)->index();
            $table->date('run_date');
            $table->string('note', 500)->nullable();
            // Sums of the lines, kept while the run is a draft and fixed afterwards.
            $table->decimal('earnings', 15, 2)->default(0);
            $table->decimal('deductions', 15, 2)->default(0);
            $table->decimal('net', 15, 2)->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            WorkflowColumns::add($table);
            $table->timestamps();
        });

        Schema::create('payroll_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            // "employee:month" while the run counts, NULL once it is cancelled or reversed: one salary per employee and month.
            $table->string('active_key', 40)->nullable()->unique();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->string('department')->nullable();
            $table->string('designation')->nullable();
            $table->decimal('monthly_basic', 15, 2);
            $table->unsignedTinyInteger('month_days');
            $table->unsignedTinyInteger('employed_days');
            $table->decimal('daily_rate', 15, 4);
            $table->decimal('hourly_rate', 15, 4);
            $table->string('attendance', 10)->nullable(); // daily, summary, or NULL when nothing was entered
            $table->decimal('present_days', 4, 1)->default(0);
            $table->decimal('absent_days', 4, 1)->default(0);
            $table->decimal('paid_leave_days', 4, 1)->default(0);
            $table->decimal('unpaid_leave_days', 4, 1)->default(0);
            $table->unsignedInteger('late_minutes')->default(0);
            $table->unsignedSmallInteger('late_count')->default(0);
            $table->unsignedInteger('overtime_minutes')->default(0);
            $table->decimal('earnings', 15, 2);
            $table->decimal('deductions', 15, 2);
            $table->decimal('net', 15, 2);
            $table->decimal('carried_forward', 15, 2)->default(0); // deductions this pay could not cover
            $table->string('fingerprint', 32); // of everything above, to notice changes before approval
            $table->timestamps();
            $table->unique(['payroll_run_id', 'employee_id']);
        });

        Schema::create('payroll_components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_line_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('sort');
            $table->string('kind', 20);
            $table->string('label', 150);
            $table->foreignId('allowance_type_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('employee_loan_id')->nullable()->constrained()->restrictOnDelete();
            $table->decimal('calculated', 15, 2);
            $table->decimal('entered', 15, 2)->nullable(); // typed instead of the calculated value, with a reason
            $table->string('reason', 500)->nullable();
            $table->decimal('amount', 15, 2); // what is paid or taken in the end
            $table->index(['employee_loan_id', 'kind']);
        });

        Schema::create('payroll_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_run_id')->constrained()->restrictOnDelete();
            $table->foreignId('voucher_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('payroll_payment_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_payment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payroll_line_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 15, 2);
            $table->unique(['payroll_payment_id', 'payroll_line_id']);
        });
    }

    public function down(): void
    {
        foreach (['payroll_payment_lines', 'payroll_payments', 'payroll_components', 'payroll_lines', 'payroll_runs', 'loan_repayments', 'loan_installments', 'employee_loans'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
