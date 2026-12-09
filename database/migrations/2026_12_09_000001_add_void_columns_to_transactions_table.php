<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Voiding (docs/implementation.md 2.1). A wrong transaction is never edited or
 * deleted: the owner voids it — its balance effect is reversed and it stops
 * counting — and the correct one is recorded fresh.
 *
 * The reference moves from reference_number to voided_reference, because the
 * corrected transaction is the same real GCash transfer and must be able to use
 * the same reference under the unique index.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dateTime('voided_at')->nullable()->after('charge_paid_in');
            $table->foreignId('voided_by')->nullable()->after('voided_at')->constrained('users')->nullOnDelete();
            $table->string('void_reason', 150)->nullable()->after('voided_by');
            $table->string('voided_reference')->nullable()->after('void_reason');
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('voided_by');
            $table->dropColumn(['voided_at', 'void_reason', 'voided_reference']);
        });
    }
};
