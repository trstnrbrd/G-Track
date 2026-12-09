<?php

namespace Tests\Feature;

use App\Models\Balance;
use App\Models\DailySession;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Voiding (docs/implementation.md 2.1, decision D1): the owner only, today's
 * open day only. A void reverses exactly what the transaction did to both
 * balances and removes it from every total, but the row stays.
 */
class VoidTransactionTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $staff;

    private DailySession $session;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create(['role' => User::ROLE_OWNER]);
        $this->staff = User::factory()->create(['role' => User::ROLE_STAFF]);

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

    /** Record through the real endpoint, so the balances really move. */
    private function record(string $type, float $amount, string $paidIn, ?string $reference = null): Transaction
    {
        $this->actingAs($this->staff)->post(route('transactions.store'), [
            'type' => $type,
            'amount' => $amount,
            'charge_paid_in' => $paidIn,
            'mobile_number' => '09171234567',
            'reference_number' => $reference ?? 'REF-'.uniqid(),
        ])->assertSessionHasNoErrors();

        return Transaction::latest('id')->firstOrFail();
    }

    private function void(Transaction $transaction, ?User $as = null, string $reason = 'Wrong amount')
    {
        return $this->actingAs($as ?? $this->owner)
            ->post(route('transactions.void', $transaction), ['void_reason' => $reason]);
    }

    private function assertBalances(float $gcash, float $cash): void
    {
        $balance = Balance::current();
        $this->assertEquals($gcash, (float) $balance->gcash_balance, 'GCash');
        $this->assertEquals($cash, (float) $balance->cash_balance, 'Cash');
    }

    /** All four fee scenarios from CLAUDE.md come back to exactly where they started. */
    public static function scenarios(): array
    {
        return [
            'cash in, fee in cash' => ['cash_in', 'cash'],
            'cash in, fee deducted' => ['cash_in', 'gcash'],
            'cash out, fee in cash' => ['cash_out', 'cash'],
            'cash out, fee in gcash' => ['cash_out', 'gcash'],
        ];
    }

    #[DataProvider('scenarios')]
    public function test_voiding_puts_both_balances_back_exactly(string $type, string $paidIn): void
    {
        $transaction = $this->record($type, 1000, $paidIn);
        $this->assertNotEquals(7000, (float) Balance::current()->gcash_balance, 'recording moved the balances');

        $this->void($transaction)->assertRedirect()->assertSessionHasNoErrors();

        $this->assertBalances(7000, 3000);

        $transaction->refresh();
        $this->assertTrue($transaction->isVoided());
        $this->assertSame($this->owner->id, $transaction->voided_by);
        $this->assertSame('Wrong amount', $transaction->void_reason);
    }

    public function test_staff_cannot_void(): void
    {
        $transaction = $this->record('cash_in', 1000, 'cash');

        $this->void($transaction, $this->staff)->assertForbidden();

        $this->assertFalse($transaction->fresh()->isVoided());
        $this->assertBalances(6000, 4015);
    }

    public function test_a_closed_day_cannot_be_voided(): void
    {
        $transaction = $this->record('cash_in', 1000, 'cash');
        $this->session->close(6000, 4015);
        Balance::current()->update(['cash_balance' => 0]); // End Day zeroes cash

        $this->void($transaction)->assertSessionHas('swal.title', 'Not voided');

        $this->assertFalse($transaction->fresh()->isVoided());
        $this->assertBalances(6000, 0);
    }

    public function test_a_void_that_would_make_a_balance_negative_is_refused(): void
    {
        $transaction = $this->record('cash_in', 1000, 'cash'); // cash +1015
        Balance::current()->update(['cash_balance' => 500]);   // the cash has since gone out

        $this->void($transaction)->assertSessionHas('swal.title', 'Not voided');

        $this->assertFalse($transaction->fresh()->isVoided());
        $this->assertBalances(6000, 500);
    }

    public function test_voiding_twice_does_not_reverse_twice(): void
    {
        $transaction = $this->record('cash_out', 1000, 'gcash');

        $this->void($transaction);
        $this->void($transaction)->assertSessionHas('swal.title', 'Not voided');

        $this->assertBalances(7000, 3000);
    }

    public function test_a_reason_is_required(): void
    {
        $transaction = $this->record('cash_in', 1000, 'cash');

        $this->void($transaction, reason: '  ')
            ->assertSessionHasErrorsIn('voidTransaction', 'void_reason');

        $this->assertFalse($transaction->fresh()->isVoided());
    }

    public function test_the_reference_can_be_used_again_for_the_corrected_transaction(): void
    {
        $wrong = $this->record('cash_out', 1000, 'gcash', '1234567890123');
        $this->void($wrong);

        $this->assertNull($wrong->fresh()->reference_number);
        $this->assertSame('1234567890123', $wrong->fresh()->displayReference());

        $right = $this->record('cash_out', 1500, 'gcash', '1234567890123');
        $this->assertSame('1234567890123', $right->reference_number);
    }

    public function test_a_voided_transaction_cannot_be_edited(): void
    {
        $transaction = $this->record('cash_in', 1000, 'cash');
        $this->void($transaction);

        $this->actingAs($this->owner)->patch(route('transactions.update', $transaction), [
            'mobile_number' => '09179999999',
        ])->assertForbidden();
    }

    public function test_voided_transactions_are_left_out_of_every_total_but_still_listed(): void
    {
        $kept = $this->record('cash_in', 1000, 'cash');    // fee 15
        $voided = $this->record('cash_in', 2000, 'cash');  // fee 20
        $this->void($voided);

        $this->assertEquals(15, $this->session->fresh()->earnings());

        $dashboard = $this->actingAs($this->owner)->get(route('dashboard'))->assertOk();
        $this->assertEquals(1000, (float) $dashboard->viewData('stats')['cash_in']);
        $this->assertSame(1, $dashboard->viewData('stats')['count']);

        $history = $this->actingAs($this->owner)->get(route('history'))->assertOk();
        $this->assertEquals(1000, $history->viewData('summary')['cash_in']);
        $this->assertSame(1, $history->viewData('summary')['count']);
        $this->assertCount(2, $history->viewData('transactions'), 'the voided row is still listed');
        $history->assertSee('Voided');

        $balance = $this->actingAs($this->owner)->get(route('balance'))->assertOk();
        $this->assertEquals(15, (float) $balance->viewData('totals')[$this->session->id]->earnings);
    }

    public function test_only_the_owner_on_the_open_day_gets_the_void_option(): void
    {
        $transaction = $this->record('cash_in', 1000, 'cash');

        $this->actingAs($this->owner);
        $this->assertNotNull($transaction->fresh()->editPayload()['voidUrl']);

        $this->actingAs($this->staff);
        $this->assertNull($transaction->fresh()->editPayload()['voidUrl']);

        $this->session->close(6000, 4015);
        $this->actingAs($this->owner);
        $this->assertNull($transaction->fresh()->editPayload()['voidUrl']);
    }
}
