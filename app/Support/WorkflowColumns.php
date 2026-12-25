<?php

namespace App\Support;

use Illuminate\Database\Schema\Blueprint;

/**
 * The columns every approvable document shares (see App\Models\Concerns\HasWorkflow).
 * Used by migrations that have already run: never change what add() creates, add a new migration instead.
 */
final class WorkflowColumns
{
    public const FOREIGN = ['approved_by', 'posted_by', 'cancelled_by', 'reversed_by', 'updated_by'];

    public static function add(Blueprint $table, bool $legacyRows = false): void
    {
        // NULL = a record made before double-entry that has not been converted yet.
        $column = $table->string('doc_status', 20)->index();
        $legacyRows ? $column->nullable() : $column->default('Draft');
        $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
        $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
        $table->timestamp('approved_at')->nullable();
        $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
        $table->timestamp('posted_at')->nullable();
        $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
        $table->timestamp('cancelled_at')->nullable();
        $table->foreignId('reversed_by')->nullable()->constrained('users')->nullOnDelete();
        $table->date('reversed_on')->nullable();
        $table->string('status_reason', 500)->nullable();
        $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
        $table->foreignId('reversal_entry_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
    }

    public static function names(): array
    {
        return ['doc_status', 'updated_by', 'approved_by', 'approved_at', 'posted_by', 'posted_at', 'cancelled_by',
            'cancelled_at', 'reversed_by', 'reversed_on', 'status_reason', 'journal_entry_id', 'reversal_entry_id'];
    }
}
