<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Decision D4: the database refuses money rows that can't be right, even
     * if validation is bypassed (tinker, a bad import, a future bug). The
     * request validation is still the first line and gives the friendly
     * message; these are the backstop, and a violation is a 500, not a form
     * error.
     *
     * MySQL / MariaDB only (MariaDB enforces CHECK since 10.2, MySQL since
     * 8.0.16). SQLite can't add a CHECK to an existing table, so the test
     * suite doesn't have them.
     *
     * capital_entries.purpose is deliberately left out: it's a label, and a
     * CHECK would mean a migration every time the owner wants a new purpose.
     */
    private const CHECKS = [
        'transactions' => [
            'chk_transactions_amount_positive' => 'amount > 0',
            'chk_transactions_charge_not_negative' => 'service_charge >= 0',
        ],
        'store_sales' => [
            'chk_store_sales_amount_positive' => 'amount > 0',
        ],
        'capital_entries' => [
            'chk_capital_entries_amount_positive' => 'amount > 0',
            'chk_capital_entries_kind' => "kind in ('borrow', 'repay', 'capital')",
            'chk_capital_entries_balance' => "balance is null or balance in ('cash', 'gcash')",
        ],
        'balance_adjustments' => [
            'chk_balance_adjustments_amount_positive' => 'amount > 0',
        ],
        // Every write path already refuses to take a balance below zero.
        'balances' => [
            'chk_balances_cash_not_negative' => 'cash_balance >= 0',
            'chk_balances_gcash_not_negative' => 'gcash_balance >= 0',
        ],
        'daily_sessions' => [
            'chk_daily_sessions_opening_not_negative' => 'opening_cash_balance >= 0 and opening_gcash_balance >= 0',
            'chk_daily_sessions_closing_not_negative' => '(closing_cash_balance is null or closing_cash_balance >= 0) and (closing_gcash_balance is null or closing_gcash_balance >= 0)',
            'chk_daily_sessions_counted_not_negative' => 'counted_cash is null or counted_cash >= 0',
        ],
    ];

    public function up(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        foreach (self::CHECKS as $table => $checks) {
            foreach ($checks as $name => $condition) {
                DB::statement("alter table `{$table}` add constraint `{$name}` check ({$condition})");
            }
        }
    }

    public function down(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        // "drop constraint" works on both MariaDB and MySQL 8.0.19+.
        foreach (self::CHECKS as $table => $checks) {
            foreach (array_keys($checks) as $name) {
                DB::statement("alter table `{$table}` drop constraint `{$name}`");
            }
        }
    }
};
