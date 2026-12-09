<?php

namespace Tests\Feature;

use App\Models\Balance;
use App\Models\DailySession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * End Day cash count (docs/implementation.md 2.2, decision D2): the drawer is
 * counted at closing; kulang / sobra is shown, never blocks closing.
 */
class EndDayCountTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private DailySession $session;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();

        // The system expects ₱3,000 in the drawer.
        Balance::current()->update(['gcash_balance' => 7000, 'cash_balance' => 3000]);

        $this->session = DailySession::create([
            'user_id' => $this->user->id,
            'opening_gcash_balance' => 7000,
            'opening_cash_balance' => 3000,
            'status' => DailySession::STATUS_ACTIVE,
            'active_guard' => 1,
            'started_at' => now(),
        ]);
    }

    private function endDay(array $data)
    {
        return $this->actingAs($this->user)->post(route('day.end'), $data);
    }

    public function test_the_day_cannot_end_without_a_count(): void
    {
        $this->endDay([])->assertSessionHasErrors('counted_cash');

        $this->assertTrue($this->session->fresh()->isActive());
    }

    public function test_a_negative_count_is_rejected(): void
    {
        $this->endDay(['counted_cash' => -1])->assertSessionHasErrors('counted_cash');

        $this->assertTrue($this->session->fresh()->isActive());
    }

    public function test_a_short_drawer_is_recorded_and_flagged_but_still_closes(): void
    {
        $this->endDay(['counted_cash' => 2900, 'count_note' => '  Gave ₱100 change twice  '])
            ->assertSessionHas('swal.icon', 'warning')
            ->assertSessionHas('swal.text', fn ($text) => str_contains($text, 'short by ₱100.00'));

        $session = $this->session->fresh();
        $this->assertFalse($session->isActive());
        $this->assertEquals(3000, (float) $session->closing_cash_balance, 'expected is still stored as-is');
        $this->assertEquals(2900, (float) $session->counted_cash);
        $this->assertEquals(-100, $session->cashVariance());
        $this->assertSame('Gave ₱100 change twice', $session->count_note);
    }

    public function test_an_over_drawer_reads_as_over(): void
    {
        $this->endDay(['counted_cash' => 3050])
            ->assertSessionHas('swal.text', fn ($text) => str_contains($text, 'over by ₱50.00'));

        $this->assertEquals(50, $this->session->fresh()->cashVariance());
    }

    public function test_a_matching_count_is_a_plain_success_and_a_blank_note_is_null(): void
    {
        $this->endDay(['counted_cash' => 3000, 'count_note' => '   '])
            ->assertSessionHas('swal.icon', 'success')
            ->assertSessionHas('swal.text', fn ($text) => str_contains($text, 'it matches'));

        $this->assertSame(0.0, $this->session->fresh()->cashVariance());
        $this->assertNull($this->session->fresh()->count_note);
    }

    public function test_the_balance_page_shows_the_count(): void
    {
        $this->endDay(['counted_cash' => 2900]);

        $this->actingAs($this->user)->get(route('balance'))
            ->assertOk()
            ->assertSee('short ₱100.00');
    }

    public function test_an_auto_closed_day_reads_as_not_counted(): void
    {
        $this->session->close(7000, 3000, auto: true);

        $this->assertNull($this->session->fresh()->cashVariance());

        $this->actingAs($this->user)->get(route('balance'))
            ->assertOk()
            ->assertSee('not counted');
    }
}
