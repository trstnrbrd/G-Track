<?php

namespace Tests\Feature;

use App\Models\DailySession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Phase 3 (docs/implementation.md): deactivate instead of delete (D3), change
 * role, and the shop is never left without an active owner.
 */
class AccountAccessTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create(['name' => 'Marites Owner', 'role' => User::ROLE_OWNER]);
        $this->staff = User::factory()->create(['name' => 'Papa Staff', 'role' => User::ROLE_STAFF]);
    }

    // ---- deactivate ----------------------------------------------------------

    public function test_the_owner_can_deactivate_staff_and_they_are_signed_out(): void
    {
        DB::table('sessions')->insert([
            'id' => Str::random(40), 'user_id' => $this->staff->id, 'ip_address' => '127.0.0.1',
            'user_agent' => 'phone', 'payload' => '', 'last_activity' => time(),
        ]);
        $oldToken = $this->staff->remember_token;

        $this->actingAs($this->owner)->post(route('user-management.deactivate', $this->staff))
            ->assertSessionHas('swal.icon', 'success');

        $staff = $this->staff->fresh();
        $this->assertTrue($staff->isDeactivated());
        $this->assertNotSame($oldToken, $staff->remember_token);
        $this->assertSame(0, DB::table('sessions')->where('user_id', $staff->id)->count());
    }

    public function test_a_deactivated_account_keeps_its_name_on_what_it_recorded(): void
    {
        $session = DailySession::create([
            'user_id' => $this->staff->id,
            'opening_gcash_balance' => 0,
            'opening_cash_balance' => 0,
            'status' => DailySession::STATUS_ACTIVE,
            'active_guard' => 1,
            'started_at' => now(),
        ]);

        $this->actingAs($this->owner)->post(route('user-management.deactivate', $this->staff));

        $this->assertNotNull(User::find($this->staff->id), 'deactivated, not deleted');
        $this->assertSame('Papa Staff', $session->fresh()->user->name);
    }

    public function test_a_deactivated_account_cannot_log_in(): void
    {
        $password = Str::random(20);
        $this->staff->forceFill(['password' => $password, 'deactivated_at' => now()])->save();

        $this->post(route('login'), ['email' => $this->staff->email, 'password' => $password])
            ->assertSessionHasErrors(['email' => 'This account has been deactivated. Ask the shop owner if you need it back.']);

        $this->assertGuest();
    }

    public function test_a_wrong_password_does_not_reveal_that_an_account_is_deactivated(): void
    {
        $this->staff->forceFill(['deactivated_at' => now()])->save();

        $this->post(route('login'), ['email' => $this->staff->email, 'password' => Str::random(20)])
            ->assertSessionHasErrors(['email' => trans('auth.failed')]);
    }

    public function test_someone_already_logged_in_is_signed_out_on_their_next_request(): void
    {
        $this->staff->forceFill(['deactivated_at' => now()])->save();

        $this->actingAs($this->staff)->get(route('dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('status');

        $this->assertGuest();
    }

    public function test_a_reactivated_account_can_log_in_again(): void
    {
        $password = Str::random(20);
        $this->staff->forceFill(['password' => $password, 'deactivated_at' => now()])->save();

        $this->actingAs($this->owner)->post(route('user-management.reactivate', $this->staff))
            ->assertSessionHas('swal.icon', 'success');
        $this->assertFalse($this->staff->fresh()->isDeactivated());

        auth()->logout();
        $this->post(route('login'), ['email' => $this->staff->email, 'password' => $password]);
        $this->assertAuthenticatedAs($this->staff->fresh());
    }

    // ---- change role -----------------------------------------------------------

    public function test_the_owner_can_promote_and_demote(): void
    {
        $this->actingAs($this->owner)->patch(route('user-management.role', $this->staff), ['role' => User::ROLE_OWNER])
            ->assertSessionHas('swal.icon', 'success');
        $this->assertTrue($this->staff->fresh()->isSuperAdmin());

        $this->actingAs($this->owner)->patch(route('user-management.role', $this->staff), ['role' => User::ROLE_STAFF]);
        $this->assertFalse($this->staff->fresh()->isSuperAdmin());
    }

    public function test_an_unknown_role_is_rejected(): void
    {
        $this->actingAs($this->owner)->patch(route('user-management.role', $this->staff), ['role' => 'god'])
            ->assertSessionHasErrors('role');
    }

    public function test_staff_cannot_change_roles_or_access(): void
    {
        $this->actingAs($this->staff)->patch(route('user-management.role', $this->staff), ['role' => User::ROLE_OWNER])->assertForbidden();
        $this->actingAs($this->staff)->post(route('user-management.deactivate', $this->owner))->assertForbidden();
        $this->actingAs($this->staff)->post(route('user-management.reactivate', $this->staff))->assertForbidden();

        $this->assertFalse($this->staff->fresh()->isSuperAdmin());
        $this->assertFalse($this->owner->fresh()->isDeactivated());
    }

    // ---- never zero owners -----------------------------------------------------

    public function test_an_owner_cannot_deactivate_or_demote_themselves(): void
    {
        $this->actingAs($this->owner)->post(route('user-management.deactivate', $this->owner))
            ->assertSessionHas('swal.title', "You can't deactivate yourself");
        $this->actingAs($this->owner)->patch(route('user-management.role', $this->owner), ['role' => User::ROLE_STAFF])
            ->assertSessionHas('swal.title', "You can't demote yourself");

        $owner = $this->owner->fresh();
        $this->assertFalse($owner->isDeactivated());
        $this->assertTrue($owner->isSuperAdmin());
    }

    public function test_another_owner_can_be_removed_while_one_remains(): void
    {
        $second = User::factory()->create(['role' => User::ROLE_OWNER]);

        $this->actingAs($this->owner)->post(route('user-management.deactivate', $second))
            ->assertSessionHas('swal.icon', 'success');

        $this->assertTrue($second->fresh()->isDeactivated());
    }

    public function test_the_last_active_owner_cannot_be_deactivated_or_demoted(): void
    {
        // Normally the self-check alone keeps one owner (the acting owner).
        // This is the race it doesn't cover: the acting owner was demoted a
        // moment ago by someone else, so the target is the only active owner
        // left in the database. The locked count has to catch it.
        $target = User::factory()->create(['role' => User::ROLE_OWNER]);
        $this->owner->forceFill(['role' => User::ROLE_STAFF])->save();
        $acting = $this->owner->fresh()->forceFill(['role' => User::ROLE_OWNER]); // stale in-memory copy

        $this->actingAs($acting)->post(route('user-management.deactivate', $target))
            ->assertSessionHas('swal.title', 'At least one owner is needed');
        $this->actingAs($acting)->patch(route('user-management.role', $target), ['role' => User::ROLE_STAFF])
            ->assertSessionHas('swal.title', 'At least one owner is needed');

        $target = $target->fresh();
        $this->assertFalse($target->isDeactivated());
        $this->assertTrue($target->isSuperAdmin());
    }

    // ---- the page ----------------------------------------------------------------

    public function test_the_page_shows_deactivated_accounts_and_filters_them(): void
    {
        $this->staff->forceFill(['deactivated_at' => now()])->save();
        $active = User::factory()->create(['name' => 'Ate Active', 'role' => User::ROLE_STAFF]);

        $this->actingAs($this->owner)->get(route('user-management'))
            ->assertOk()
            ->assertSee('Papa Staff')
            ->assertSee('Deactivated')
            ->assertSee('Reactivate');

        $this->actingAs($this->owner)->get(route('user-management', ['status' => 'active']))
            ->assertSee('Ate Active')
            ->assertDontSee('Papa Staff');

        $this->actingAs($this->owner)->get(route('user-management', ['status' => 'deactivated']))
            ->assertSee('Papa Staff')
            ->assertDontSee('Ate Active');
    }
}
