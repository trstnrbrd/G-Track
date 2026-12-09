<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Phase 1 (docs/implementation.md): the leftover Breeze pages are gone, "/"
 * goes straight to work, every error code has a GTrack page, and the
 * keep-alive ping behaves.
 */
class ErrorPagesAndRoutesTest extends TestCase
{
    use RefreshDatabase;

    // ---- leftover pages removed -------------------------------------------------

    public function test_the_old_profile_page_with_delete_account_is_gone(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/profile')->assertNotFound();
        $this->actingAs($user)->delete('/profile', ['password' => 'password'])->assertNotFound();

        $this->assertModelExists($user);
    }

    public function test_email_verification_routes_are_gone(): void
    {
        $this->actingAs(User::factory()->create())->get('/verify-email')->assertNotFound();
    }

    // ---- home -----------------------------------------------------------------

    public function test_home_sends_a_signed_in_user_to_the_dashboard(): void
    {
        $this->actingAs(User::factory()->create())->get('/')->assertRedirect('/dashboard');
    }

    public function test_home_sends_a_guest_to_login(): void
    {
        $this->get('/')->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertRedirect('/login');
    }

    // ---- error pages ------------------------------------------------------------

    public function test_404_page(): void
    {
        $this->get('/no-such-page')
            ->assertNotFound()
            ->assertSee('Page not found')
            ->assertSee('Back to GTrack');
    }

    public function test_403_page_shows_the_owner_only_reason(): void
    {
        $staff = User::factory()->create(['role' => User::ROLE_STAFF]);

        $this->actingAs($staff)->get('/capital')
            ->assertForbidden()
            ->assertSee('This page is for the owner only.')
            ->assertSee('Ask the shop owner');
    }

    public function test_419_page_says_nothing_was_recorded(): void
    {
        Route::get('/_test/419', fn () => abort(419));

        $this->get('/_test/419')
            ->assertStatus(419)
            ->assertSee('Your session expired')
            ->assertSee('Nothing was recorded')
            ->assertSee('Log in again');
    }

    public function test_429_page(): void
    {
        Route::get('/_test/429', fn () => abort(429));

        $this->get('/_test/429')->assertStatus(429)->assertSee('Too many attempts');
    }

    public function test_500_page_when_debug_is_off(): void
    {
        config(['app.debug' => false]);
        Route::get('/_test/500', fn () => throw new \RuntimeException('boom'));

        $this->get('/_test/500')
            ->assertStatus(500)
            ->assertSee('Something went wrong')
            ->assertSee('Nothing was recorded')
            ->assertDontSee('boom');
    }

    public function test_503_page(): void
    {
        Route::get('/_test/503', fn () => abort(503));

        $this->get('/_test/503')->assertStatus(503)->assertSee('GTrack is being updated');
    }

    // ---- keep-alive -------------------------------------------------------------

    public function test_keep_alive_answers_a_signed_in_user(): void
    {
        $this->actingAs(User::factory()->create())->get('/keep-alive')->assertNoContent();
    }

    public function test_keep_alive_says_401_once_the_session_is_gone_so_the_page_reloads(): void
    {
        $this->getJson('/keep-alive')->assertUnauthorized();
    }

    public function test_app_pages_carry_the_keep_alive_url(): void
    {
        $this->actingAs(User::factory()->create())->get('/dashboard')
            ->assertOk()
            ->assertSee('name="gtrack-keepalive"', false);
    }
}
