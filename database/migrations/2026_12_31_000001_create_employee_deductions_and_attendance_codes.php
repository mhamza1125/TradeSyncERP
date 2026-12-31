<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Deductions set by company rules (SOPs), and the number that identifies an employee on the attendance machine. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deduction_types', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('basis', 10); // fixed = PKR, days = days of basic pay
            $table->decimal('default_value', 15, 2);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('employee_deductions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->foreignId('deduction_type_id')->constrained()->restrictOnDelete();
            $table->date('incident_date');
            $table->string('basis', 10); // copied from the type: a later change of the rule doesn't change what was recorded
            $table->decimal('value', 15, 2);
            $table->string('note', 500)->nullable();
            $table->string('status', 10)->default('Active'); // Active, Cancelled
            $table->string('cancel_reason', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['employee_id', 'status', 'incident_date']);
        });

        Schema::table('payroll_components', function (Blueprint $table) {
            $table->foreignId('employee_deduction_id')->nullable()->after('employee_loan_id')->constrained()->restrictOnDelete();
        });

        Schema::table('employees', function (Blueprint $table) {
            $table->string('attendance_code', 30)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropUnique(['attendance_code']);
            $table->dropColumn('attendance_code');
        });
        Schema::table('payroll_components', fn (Blueprint $table) => $table->dropConstrainedForeignId('employee_deduction_id'));
        Schema::dropIfExists('employee_deductions');
        Schema::dropIfExists('deduction_types');
    }
};
