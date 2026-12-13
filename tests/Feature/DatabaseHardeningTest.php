<?php

namespace Tests\Feature;

use App\Models\Balance;
use App\Models\DailySession;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Phase 4 (docs/implementation.md): day filters as index-friendly ranges, the
 * transactions → daily_sessions foreign key, and stricter money validation.
 *
 * The CHECK constraints are MySQL / MariaDB only (see the migration), so they
 * aren't tested here; they were verified by hand against MariaDB.
 */
class DatabaseHardeningTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private DailySession $session;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create(['role' => User::ROLE_OWNER]);

        Balance::current()->update(['gcash_balance' => 7000, 'cash_balance' => 3000]);

        $this->session = DailySession::create([
            'user_id' => $this->owner->id,
            'opening_gcash_balance' => 7000,
            'opening_cash_balance' => 3000,
            'status' => DailySession::STATUS_ACTIVE,
            'active_guard' => 1,
            'started_at' => now(),
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function txnAt(string $when): Transaction
    {
        $transaction = Transaction::create([
            'daily_session_id' => $this->session->id,
            'user_id' => $this->owner->id,
            'type' => Transaction::TYPE_CASH_IN,
            'mobile_number' => '09171234567',
            'reference_number' => 'REF-'.uniqid(),
            'amount' => 100,
            'service_charge' => 10,
            'charge_paid_in' => Transaction::PAID_IN_CASH,
        ]);
        $transaction->forceFill(['created_at' => Carbon::parse($when)])->save();

        return $transaction;
    }

    // ---- day ranges --------------------------------------------------------------

    public function test_today_covers_the_whole_day_and_nothing_past_midnight(): void
    {
        Carbon::setTestNow('2026-12-14 15:00:00');

        $first = $this->txnAt('2026-12-14 00:00:00');
        $last = $this->txnAt('2026-12-14 23:59:59');
        $this->txnAt('2026-12-13 23:59:59');
        $this->txnAt('2026-12-15 00:00:00');

        $ids = Transaction::matchingFilters(['range' => 'today'])->pluck('id')->sort()->values()->all();

        $this->assertSame([$first->id, $last->id], $ids);
    }

    public function test_a_custom_range_includes_the_whole_last_day(): void
    {
        $this->txnAt('2026-12-09 23:59:59');
        $from = $this->txnAt('2026-12-10 00:00:00');
        $to = $this->txnAt('2026-12-12 23:59:59');
        $this->txnAt('2026-12-13 00:00:00');

        $ids = Transaction::matchingFilters(['range' => 'custom', 'from' => '2026-12-10', 'to' => '2026-12-12'])
            ->pluck('id')->sort()->values()->all();

        $this->assertSame([$from->id, $to->id], $ids);
    }

    public function test_history_and_its_pdf_use_the_same_filter(): void
    {
        Carbon::setTestNow('2026-12-14 15:00:00');
        $this->txnAt('2026-12-14 09:00:00');
        $this->txnAt('2026-12-13 09:00:00');

        $this->actingAs($this->owner)->get(route('history', ['range' => 'today']))
            ->assertOk()
            ->assertViewHas('summary', fn ($summary) => $summary['count'] === 1);

        $this->actingAs($this->owner)->get(route('export.transactions', ['range' => 'today']))->assertOk();
    }

    // ---- foreign key -------------------------------------------------------------

    public function test_a_transaction_cannot_point_at_a_day_that_does_not_exist(): void
    {
        $this->expectException(QueryException::class);

        Transaction::create([
            'daily_session_id' => 987654,
            'type' => Transaction::TYPE_CASH_IN,
            'amount' => 100,
            'service_charge' => 10,
            'charge_paid_in' => Transaction::PAID_IN_CASH,
        ]);
    }

    public function test_a_day_with_transactions_cannot_be_deleted(): void
    {
        $this->txnAt('2026-12-14 09:00:00');

        $this->expectException(QueryException::class);

        $this->session->delete();
    }

    // ---- money validation ----------------------------------------------------------

    /** @return array<string, array{string}> */
    public static function badAmounts(): array
    {
        return [
            'three decimals' => ['100.555'],
            'scientific notation' => ['1e3'],
        ];
    }

    #[DataProvider('badAmounts')]
    public function test_a_transaction_amount_must_be_pesos_and_centavos(string $amount): void
    {
        $this->actingAs($this->owner)->post(route('transactions.store'), [
            'type' => Transaction::TYPE_CASH_IN,
            'amount' => $amount,
            'charge_paid_in' => Transaction::PAID_IN_CASH,
            'mobile_number' => '09171234567',
        ])->assertSessionHasErrors(['amount' => 'Use at most 2 decimal places (centavos).']);

        $this->assertSame(0, Transaction::count());
    }

    public function test_centavos_are_still_fine(): void
    {
        $this->actingAs($this->owner)->post(route('transactions.store'), [
            'type' => Transaction::TYPE_CASH_IN,
            'amount' => '150.50',
            'charge_paid_in' => Transaction::PAID_IN_CASH,
            'mobile_number' => '09171234567',
        ])->assertSessionHasNoErrors();

        $this->assertEquals(150.50, (float) Transaction::sole()->amount);
    }

    #[DataProvider('badAmounts')]
    public function test_every_other_money_field_has_the_same_rule(string $amount): void
    {
        $this->actingAs($this->owner);

        $this->post(route('store.sales.store'), ['amount' => $amount])->assertSessionHasErrors('amount');
        $this->post(route('capital.entries.store'), ['kind' => 'capital', 'amount' => $amount, 'source' => 'none'])->assertSessionHasErrors('amount');
        $this->post(route('balance.adjustments.store'), ['account' => 'cash', 'direction' => 'add', 'amount' => $amount, 'reason' => 'Test'])
            ->assertSessionHasErrorsIn('adjustBalance', 'amount');
        $this->post(route('day.end'), ['counted_cash' => $amount])->assertSessionHasErrors('counted_cash');

        $this->session->close(7000, 3000);
        $this->post(route('day.start'), ['starting_gcash' => $amount, 'starting_cash' => 0])->assertSessionHasErrors('starting_gcash');
    }

    public function test_a_profile_email_is_stored_lowercase(): void
    {
        $this->actingAs($this->owner)->patch(route('settings.profile'), [
            'name' => 'Marites',
            'email' => '  Marites@Example.COM ',
        ]);

        $this->assertSame('marites@example.com', $this->owner->fresh()->email);
    }
}
