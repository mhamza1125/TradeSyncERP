<?php

use App\Support\WorkflowColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Invoices with a currency and a posting state, credit notes, supplier bills, and settlements (receipts, payments, advances). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_invoices', function (Blueprint $table) {
            // NULL currency and doc_status = made before double-entry and not converted yet.
            $table->string('currency_code', 10)->nullable()->after('bank_id');
            $table->decimal('exchange_rate', 15, 6)->nullable()->after('currency_code');
            $table->decimal('base_total', 15, 2)->default(0)->after('total_amount');
            $table->decimal('amount_credited', 15, 2)->default(0)->after('amount_paid');
            $table->boolean('is_opening')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            WorkflowColumns::add($table, legacyRows: true);
        });

        Schema::create('credit_notes', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique();
            $table->foreignId('customer_invoice_id')->constrained()->restrictOnDelete();
            $table->date('credit_date')->index();
            // In the invoice's currency, booked at the invoice's own rate. tax_amount is part of amount.
            $table->decimal('amount', 15, 2);
            $table->decimal('tax_amount', 15, 2)->default(0);
            $table->decimal('base_amount', 15, 2)->default(0);
            $table->foreignId('ledger_account_id')->constrained()->restrictOnDelete();
            $table->string('reason', 500);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            WorkflowColumns::add($table);
            $table->timestamps();
        });

        // One list of companies with two separate roles: a factory we inspect, a vendor we owe money to, or both.
        Schema::table('suppliers', function (Blueprint $table) {
            $table->boolean('is_factory')->default(true)->after('name')->index();
            $table->boolean('is_vendor')->default(false)->after('is_factory')->index();
        });
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->foreignId('supplier_id')->nullable()->after('po_number')->constrained()->restrictOnDelete();
        });

        Schema::create('supplier_bills', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('purchase_order_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('supplier_reference', 100)->nullable()->comment("the supplier's own bill number");
            $table->date('bill_date')->index();
            $table->date('due_date')->nullable();
            $table->string('currency_code', 10)->default('PKR');
            $table->decimal('exchange_rate', 15, 6)->default(1);
            $table->decimal('total_amount', 15, 2)->default(0);
            $table->decimal('base_total', 15, 2)->default(0);
            $table->decimal('amount_paid', 15, 2)->default(0);
            $table->decimal('amount_due', 15, 2)->default(0);
            $table->string('status', 20)->default('Draft')->index();
            $table->boolean('is_opening')->default(false);
            $table->string('remarks', 1000)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            WorkflowColumns::add($table);
            $table->timestamps();
            $table->index(['supplier_id', 'supplier_reference']);
        });
        Schema::create('supplier_bill_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_bill_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ledger_account_id')->constrained()->restrictOnDelete();
            $table->string('description', 500)->nullable();
            $table->decimal('amount', 15, 2);
            $table->decimal('base_amount', 15, 2)->default(0);
            $table->timestamps();
        });

        // A receipt, payment, use of an advance or refund. Its voucher carries the approval state and the posting.
        Schema::create('settlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('voucher_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->enum('party_type', ['customer', 'supplier']);
            $table->unsignedBigInteger('party_id');
            $table->enum('kind', ['money', 'apply_advance', 'refund']);
            $table->date('settle_date')->index();
            $table->foreignId('account_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('currency', 10);
            $table->decimal('exchange_rate', 15, 6)->default(1);
            // In the party's currency. Settled in total = amount + withholding_tax + deduction.
            $table->decimal('amount', 15, 2);
            $table->decimal('withholding_tax', 15, 2)->default(0);
            $table->decimal('deduction', 15, 2)->default(0);
            $table->foreignId('deduction_account_id')->nullable()->constrained('ledger_accounts')->restrictOnDelete();
            $table->decimal('advance', 15, 2)->default(0)->comment('part not matched to a document');
            // In the cash/bank account's currency.
            $table->decimal('bank_charges', 15, 2)->default(0);
            $table->decimal('bank_amount', 15, 2)->default(0);
            $table->string('remarks', 1000)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['party_type', 'party_id', 'currency']);
        });
        Schema::create('settlement_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('settlement_id')->constrained()->cascadeOnDelete();
            $table->string('document_type');
            $table->unsignedBigInteger('document_id');
            $table->decimal('amount', 15, 2);
            $table->decimal('base_amount', 15, 2)->default(0)->comment("PKR at the document's own rate");
            $table->timestamps();
            $table->index(['document_type', 'document_id']);
            $table->unique(['settlement_id', 'document_type', 'document_id'], 'settlement_document_unique');
        });
    }

    public function down(): void
    {
        foreach (['settlement_allocations', 'settlements', 'supplier_bill_lines', 'supplier_bills', 'credit_notes'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('purchase_orders', fn (Blueprint $table) => $table->dropConstrainedForeignId('supplier_id'));
        Schema::table('suppliers', fn (Blueprint $table) => $table->dropColumn(['is_factory', 'is_vendor']));
        Schema::table('customer_invoices', function (Blueprint $table) {
            foreach ([...WorkflowColumns::FOREIGN, 'created_by', 'journal_entry_id', 'reversal_entry_id'] as $column) {
                $table->dropForeign([$column]);
            }
        });
        Schema::table('customer_invoices', fn (Blueprint $table) => $table->dropColumn([
            ...WorkflowColumns::names(), 'created_by', 'is_opening', 'amount_credited', 'base_total', 'exchange_rate', 'currency_code',
        ]));
    }
};
