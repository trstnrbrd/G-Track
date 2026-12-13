<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Phase 4 (docs/database.md gaps 5 and 6).
     *
     * - created_at: History, exports and the dashboard all filter and sort by
     *   it. Without an index every page scans the whole table, which is fine
     *   today and slow after a year or two of counter traffic.
     * - (daily_session_id, type): per-day totals split by cash in / cash out.
     *   It also covers lookups by daily_session_id alone, so the old
     *   single-column index is dropped.
     * - The foreign key makes a transaction that points at a day that doesn't
     *   exist impossible. Days are never deleted, so the default (restrict) is
     *   right: deleting a day with transactions must fail, not cascade.
     *   Checked before writing this: no orphan rows in the live data.
     */
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->index('created_at');
            $table->index(['daily_session_id', 'type']);
        });

        Schema::table('transactions', function (Blueprint $table) {
            $table->foreign('daily_session_id')->references('id')->on('daily_sessions');
            $table->dropIndex(['daily_session_id']);
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->index('daily_session_id');
        });

        Schema::table('transactions', function (Blueprint $table) {
            $table->dropForeign(['daily_session_id']);
            $table->dropIndex(['daily_session_id', 'type']);
            $table->dropIndex(['created_at']);
        });
    }
};
