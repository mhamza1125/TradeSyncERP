<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What finance:convert needs: a mark on converted journals, the old invoice figures, and the owner's answers. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('journal_entries', fn (Blueprint $t) => $t->boolean('is_converted')->default(false)->after('narration')->index());
        // The invoice row itself is converted, so its old figures are kept beside the new ones.
        Schema::table('customer_invoices', function (Blueprint $table) {
            $table->string('old_status', 20)->nullable();
            $table->decimal('old_amount_paid', 15, 2)->nullable();
            $table->decimal('old_amount_due', 15, 2)->nullable();
        });
        Schema::create('conversion_answers', function (Blueprint $table) {
            $table->string('key', 60)->primary();
            $table->string('answer', 100);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conversion_answers');
        Schema::table('customer_invoices', fn (Blueprint $t) => $t->dropColumn(['old_status', 'old_amount_paid', 'old_amount_due']));
        Schema::table('journal_entries', fn (Blueprint $t) => $t->dropColumn('is_converted'));
    }
};
