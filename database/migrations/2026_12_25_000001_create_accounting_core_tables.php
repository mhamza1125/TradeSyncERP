<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Double-entry core: chart of accounts, financial years/periods, journals. Additive: no old row changes. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ledger_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->enum('type', ['Asset', 'Liability', 'Equity', 'Income', 'Expense'])->index();
            $table->foreignId('parent_id')->nullable()->constrained('ledger_accounts')->restrictOnDelete();
            $table->boolean('is_group')->default(false);
            // Control accounts need a party on every line and are only posted by their own documents.
            $table->enum('party_type', ['customer', 'supplier', 'employee'])->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('system_key', 40)->nullable()->unique();
            $table->string('legacy_ref', 60)->nullable()->unique();
            $table->string('description', 500)->nullable();
            $table->timestamps();
        });

        Schema::table('accounts', function (Blueprint $table) {
            $table->foreignId('ledger_account_id')->nullable()->unique()->constrained('ledger_accounts')->restrictOnDelete();
            $table->decimal('overdraft_limit', 15, 2)->default(0);
        });
        Schema::table('expense_heads', function (Blueprint $table) {
            $table->foreignId('ledger_account_id')->nullable()->constrained('ledger_accounts')->restrictOnDelete();
        });

        Schema::create('accounting_settings', function (Blueprint $table) {
            $table->string('key', 60)->primary();
            $table->string('value', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('fiscal_years', function (Blueprint $table) {
            $table->id();
            $table->string('name', 20)->unique();
            $table->date('start_date')->unique();
            $table->date('end_date')->unique();
            $table->enum('status', ['Open', 'Closed'])->default('Open');
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });
        Schema::create('fiscal_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fiscal_year_id')->constrained()->restrictOnDelete();
            $table->string('name', 20);
            $table->date('start_date')->unique();
            $table->date('end_date')->unique();
            $table->enum('status', ['Open', 'Locked'])->default('Open');
            $table->foreignId('locked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('locked_at')->nullable();
            $table->string('reopen_reason', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('journal_entries', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique();
            $table->date('entry_date')->index();
            $table->foreignId('fiscal_period_id')->constrained()->restrictOnDelete();
            $table->string('type', 20)->index();
            // One posting per event of a document (e.g. "voucher:12:post"): a second one is refused by the database.
            $table->string('posting_key', 100)->unique();
            $table->nullableMorphs('source');
            $table->string('reference', 60)->nullable()->index();
            $table->string('narration', 1000)->nullable();
            $table->foreignId('reversal_of_id')->nullable()->unique()->constrained('journal_entries')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('journal_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('journal_entry_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('line_no');
            $table->foreignId('ledger_account_id')->constrained()->restrictOnDelete();
            $table->decimal('debit', 15, 2)->default(0);
            $table->decimal('credit', 15, 2)->default(0);
            $table->string('currency', 10)->default('PKR');
            $table->decimal('fc_debit', 15, 2)->default(0);
            $table->decimal('fc_credit', 15, 2)->default(0);
            $table->decimal('exchange_rate', 15, 6)->default(1);
            $table->enum('party_type', ['customer', 'supplier', 'employee'])->nullable();
            $table->unsignedBigInteger('party_id')->nullable();
            $table->string('description', 500)->nullable();
            $table->timestamps();
            $table->index(['party_type', 'party_id', 'ledger_account_id'], 'journal_lines_party_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_lines');
        Schema::dropIfExists('journal_entries');
        Schema::dropIfExists('fiscal_periods');
        Schema::dropIfExists('fiscal_years');
        Schema::dropIfExists('accounting_settings');
        Schema::table('expense_heads', fn (Blueprint $t) => $t->dropConstrainedForeignId('ledger_account_id'));
        Schema::table('accounts', function (Blueprint $t) {
            $t->dropForeign(['ledger_account_id']);
            $t->dropUnique(['ledger_account_id']);
            $t->dropColumn(['ledger_account_id', 'overdraft_limit']);
        });
        Schema::dropIfExists('ledger_accounts');
    }
};
