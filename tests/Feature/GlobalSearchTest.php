<?php

namespace Tests\Feature;

use App\Models\DailySession;
use App\Models\StoreSale;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Global search (topbar): transactions by reference / number / amount across
 * every day (voided too), store sales, and accounts for the owner only.
 */
class GlobalSearchTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $staff;

    private DailySession $session;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create(['role' => User::ROLE_OWNER, 'name' => 'Marites Owner']);
        $this->staff = User::factory()->create(['role' => User::ROLE_STAFF, 'name' => 'Lhenna Staff', 'email' => 'lhenna@example.com']);

        $this->session = DailySession::create([
            'user_id' => $this->owner->id,
            'opening_gcash_balance' => 0,
            'opening_cash_balance' => 0,
            'status' => DailySession::STATUS_ACTIVE,
            'active_guard' => 1,
            'started_at' => now(),
        ]);
    }

    private function transaction(array $overrides = []): Transaction
    {
        return Transaction::create(array_merge([
            'daily_session_id' => $this->session->id,
            'user_id' => $this->staff->id,
            'type' => 'cash_in',
            'mobile_number' => '09171234567',
            'reference_number' => 'REF-'.uniqid(),
            'amount' => 500,
            'service_charge' => 10,
            'charge_paid_in' => 'cash',
        ], $overrides));
    }

    private function search(string $q, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->staff)->get(route('search', ['q' => $q]))->assertOk();
    }

    public function test_the_page_opens_empty_with_a_box(): void
    {
        $response = $this->actingAs($this->staff)->get(route('search'))->assertOk();

        $this->assertNull($response->viewData('results'));
        $response->assertSee('Reference, mobile number or amount');
    }

    public function test_finds_a_transaction_by_part_of_its_reference(): void
    {
        $match = $this->transaction(['reference_number' => '5012345678901']);
        $this->transaction(['reference_number' => '9999999999999']);

        $found = $this->search('2345678')->viewData('results')['transactions'];

        $this->assertEquals([$match->id], $found->pluck('id')->all());
    }

    public function test_finds_a_customer_number_typed_any_way(): void
    {
        $match = $this->transaction(['mobile_number' => '09171234567']);
        $this->transaction(['mobile_number' => '09980000000']);

        foreach (['09171234567', '+63 917 123 4567', '9171234567', '1234567'] as $typed) {
            $found = $this->search($typed)->viewData('results')['transactions'];
            $this->assertEquals([$match->id], $found->pluck('id')->all(), "typed as {$typed}");
        }
    }

    public function test_finds_a_transaction_by_amount(): void
    {
        $match = $this->transaction(['amount' => 1500, 'mobile_number' => '09170000001']);
        $this->transaction(['amount' => 500, 'mobile_number' => '09170000002']);

        $found = $this->search('₱1,500')->viewData('results')['transactions'];

        $this->assertEquals([$match->id], $found->pluck('id')->all());
    }

    public function test_finds_a_voided_transaction_by_its_old_reference(): void
    {
        $voided = $this->transaction(['reference_number' => null]);
        $voided->forceFill(['voided_reference' => '7777000011112', 'voided_at' => now()])->save();

        $response = $this->search('7777000011112');

        $this->assertEquals([$voided->id], $response->viewData('results')['transactions']->pluck('id')->all());
        $response->assertSee('Voided');
    }

    public function test_finds_store_sales_by_reference_or_note(): void
    {
        $sale = StoreSale::create([
            'daily_session_id' => $this->session->id,
            'user_id' => $this->staff->id,
            'amount' => 85,
            'reference_number' => '3141592653589',
            'note' => 'Softdrinks',
        ]);

        $this->assertEquals([$sale->id], $this->search('3141592')->viewData('results')['storeSales']->pluck('id')->all());
        $this->assertEquals([$sale->id], $this->search('softdrink')->viewData('results')['storeSales']->pluck('id')->all());
    }

    public function test_accounts_are_searched_for_the_owner_only(): void
    {
        $this->assertEquals(
            [$this->staff->id],
            $this->search('lhenna', $this->owner)->viewData('results')['users']->pluck('id')->all(),
        );

        $this->assertTrue($this->search('lhenna', $this->staff)->viewData('results')['users']->isEmpty());
    }

    public function test_no_matches_says_so(): void
    {
        $this->search('nothing-like-this')->assertSee('No matches for');
    }

    public function test_a_percent_sign_is_not_a_wildcard(): void
    {
        $this->transaction(['reference_number' => '1111111111111']);

        $this->assertTrue($this->search('%')->viewData('results')['transactions']->isEmpty());
    }

    public function test_the_topbar_has_the_search_box(): void
    {
        $this->actingAs($this->staff)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('id="global-search"', false);
    }

    public function test_guests_cannot_search(): void
    {
        $this->get(route('search', ['q' => '0917']))->assertRedirect('/login');
    }
}
