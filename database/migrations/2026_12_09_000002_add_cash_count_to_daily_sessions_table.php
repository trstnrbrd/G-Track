<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * End Day cash count (docs/implementation.md 2.2, decision D2): staff count the
 * drawer at closing. closing_cash_balance is what the system expected; this is
 * what was actually there. The difference (kulang / sobra) is derived, never
 * stored. NULL = not counted: an auto-closed day, or a day closed before this.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('daily_sessions', function (Blueprint $table) {
            $table->decimal('counted_cash', 14, 2)->nullable()->after('closing_cash_balance');
            $table->string('count_note', 150)->nullable()->after('counted_cash');
        });
    }

    public function down(): void
    {
        Schema::table('daily_sessions', function (Blueprint $table) {
            $table->dropColumn(['counted_cash', 'count_note']);
        });
    }
};
