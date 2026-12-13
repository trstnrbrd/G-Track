<?php

namespace Tests\Feature;

use App\Models\Balance;
use App\Models\BalanceAdjustment;
use App\Models\DailySession;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Balance adjustments (docs/implementation.md 2.3): an owner-only correction to
 * one balance, with a reason, inside an open day, never below zero, never
 * counted as earnings.
 */
class BalanceAdjustmentTest extends TestCase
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

    private function adjust(array $overrides = [], ?User $as = null)
    {
        return $this->actingAs($as ?? $this->owner)
            ->from(route('balance'))
            ->post(route('balance.adjustments.store'), array_merge([
                'account' => 'cash',
                'direction' => 'add',
                'amount' => 100,
                'reason' => 'Found under the drawer',
            ], $overrides));
    }

    /** @return array<string, array{string, string, float, float}> */
    public static function moves(): array
    {
        // account, direction, expected cash, expected gcash
        return [
            'cash add' => ['cash', 'add', 3100, 7000],
            'cash subtract' => ['cash', 'subtract', 2900, 7000],
            'gcash add' => ['gcash', 'add', 3000, 7100],
            'gcash subtract' => ['gcash', 'subtract', 3000, 6900],
        ];
    }

    #[DataProvider('moves')]
    public function test_an_adjustment_moves_only_the_named_balance(string $account, string $direction, float $cash, float $gcash): void
    {
        $this->adjust(['account' => $account, 'direction' => $direction])
            ->assertRedirect(route('balance'))
            ->assertSessionHas('swal.icon', 'success');

        $balance = Balance::current();
        $this->assertEquals($cash, (float) $balance->cash_balance);
        $this->assertEquals($gcash, (float) $balance->gcash_balance);

        $adjustment = BalanceAdjustment::sole();
        $this->assertSame($this->session->id, $adjustment->daily_session_id);
        $this->assertSame($this->owner->id, $adjustment->user_id);
        $this->assertSame('Found under the drawer', $adjustment->reason);
    }

    public function test_staff_cannot_adjust(): void
    {
        $this->adjust(as: $this->staff)->assertForbidden();

        $this->assertSame(0, BalanceAdjustment::count());
        $this->assertEquals(3000, (float) Balance::current()->cash_balance);
    }

    public function test_it_needs_an_open_day(): void
    {
        $this->session->close(7000, 3000);

        $this->adjust()->assertSessionHas('swal.icon', 'error');

        $this->assertSame(0, BalanceAdjustment::count());
        $this->assertEquals(3000, (float) Balance::current()->cash_balance);
    }

    public function test_it_cannot_take_a_balance_below_zero(): void
    {
        $this->adjust(['direction' => 'subtract', 'amount' => 3000.01])
            ->assertSessionHas('swal.text', fn ($text) => str_contains($text, 'below zero'));

        $this->assertSame(0, BalanceAdjustment::count());
        $this->assertEquals(3000, (float) Balance::current()->cash_balance);

        // Exactly to zero is allowed: the drawer can be empty.
        $this->adjust(['direction' => 'subtract', 'amount' => 3000]);
        $this->assertEquals(0, (float) Balance::current()->cash_balance);
    }

    public function test_a_reason_is_required(): void
    {
        $this->adjust(['reason' => ''])->assertSessionHasErrorsIn('adjustBalance', 'reason');
        $this->adjust(['reason' => 'ab'])->assertSessionHasErrorsIn('adjustBalance', 'reason');

        $this->assertSame(0, BalanceAdjustment::count());
    }

    public function test_bad_input_is_rejected(): void
    {
        $this->adjust(['amount' => 0])->assertSessionHasErrorsIn('adjustBalance', 'amount');
        $this->adjust(['amount' => -5])->assertSessionHasErrorsIn('adjustBalance', 'amount');
        $this->adjust(['account' => 'tindahan'])->assertSessionHasErrorsIn('adjustBalance', 'account');
        $this->adjust(['direction' => 'double'])->assertSessionHasErrorsIn('adjustBalance', 'direction');

        $this->assertSame(0, BalanceAdjustment::count());
    }

    public function test_an_adjustment_is_never_earnings(): void
    {
        $this->adjust(['amount' => 500]);

        $this->assertEquals(0, $this->session->fresh()->earnings());
        $this->assertSame(0, Transaction::count());
    }

    public function test_the_balance_page_lists_the_day_adjustments(): void
    {
        $this->adjust(['account' => 'gcash', 'direction' => 'subtract', 'amount' => 15, 'reason' => 'GCash charged a transfer fee']);

        $this->actingAs($this->owner)->get(route('balance'))
            ->assertOk()
            ->assertSee('GCash charged a transfer fee')
            ->assertSee('−₱15.00', false)
            ->assertSee('Adjust balance');
    }

    public function test_staff_see_adjustments_but_not_the_button(): void
    {
        $this->adjust(['reason' => 'Miscounted yesterday']);

        $this->actingAs($this->staff)->get(route('balance'))
            ->assertOk()
            ->assertSee('Miscounted yesterday')
            ->assertDontSee('Adjust balance');
    }

    public function test_the_button_says_why_when_no_day_is_open(): void
    {
        $this->session->close(7000, 3000);

        $this->actingAs($this->owner)->get(route('balance'))
            ->assertOk()
            ->assertSee('To adjust a balance, start the day on the Dashboard first.');
    }

    public function test_the_daily_balance_pdf_renders_with_adjustments(): void
    {
        $this->adjust(['reason' => 'Miscounted yesterday']);

        $this->actingAs($this->owner)->get(route('export.sessions'))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }
}
