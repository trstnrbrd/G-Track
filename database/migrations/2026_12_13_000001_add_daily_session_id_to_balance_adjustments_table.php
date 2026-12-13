<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Balance adjustments (docs/implementation.md 2.3) belong to a day, so the
 * Balance page can show them on that day's row: an adjustment is the reason a
 * day's closing figures differ from opening + transactions.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('balance_adjustments', function (Blueprint $table) {
            $table->foreignId('daily_session_id')->nullable()->after('id')->constrained();
        });
    }

    public function down(): void
    {
        Schema::table('balance_adjustments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('daily_session_id');
        });
    }
};
