<?php

use App\Support\WorkflowColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Vouchers: every cash and bank movement, journal vouchers, contras and opening balances. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vouchers', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique();
            $table->enum('type', ['CPV', 'BPV', 'CRV', 'BRV', 'JV', 'CONTRA', 'OB'])->index();
            $table->date('voucher_date')->index();
            // Cash/bank account (for a contra: the one the money leaves). JV and OB have none.
            $table->foreignId('account_id')->nullable()->constrained('accounts')->restrictOnDelete();
            $table->foreignId('to_account_id')->nullable()->constrained('accounts')->restrictOnDelete();
            $table->string('currency', 10)->default('PKR');
            $table->decimal('exchange_rate', 15, 6)->default(1);
            $table->decimal('total', 15, 2)->default(0);
            $table->decimal('base_total', 15, 2)->default(0);
            $table->decimal('to_amount', 15, 2)->nullable();
            $table->string('paid_to')->nullable();
            $table->string('cheque_no', 100)->nullable();
            $table->date('cheque_date')->nullable();
            $table->string('narration', 1000)->nullable();
            // Vouchers made by another document (receipt, loan, salary payment) can't be edited by hand.
            $table->string('purpose', 30)->default('general')->index();
            $table->nullableMorphs('source');
            WorkflowColumns::add($table);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('legacy_ref', 60)->nullable()->unique();
            $table->timestamps();
        });

        Schema::create('voucher_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('voucher_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('line_no');
            $table->foreignId('ledger_account_id')->constrained()->restrictOnDelete();
            $table->enum('party_type', ['customer', 'supplier', 'employee'])->nullable();
            $table->unsignedBigInteger('party_id')->nullable();
            $table->string('description', 500)->nullable();
            $table->string('currency', 10)->default('PKR');
            $table->decimal('exchange_rate', 15, 6)->default(1);
            $table->decimal('debit', 15, 2)->default(0);
            $table->decimal('credit', 15, 2)->default(0);
            $table->decimal('base_debit', 15, 2)->default(0);
            $table->decimal('base_credit', 15, 2)->default(0);
            $table->timestamps();
            $table->index(['party_type', 'party_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('voucher_lines');
        Schema::dropIfExists('vouchers');
    }
};
