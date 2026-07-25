<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        RateLimiter::clear('login|operator@example.test|127.0.0.1');
    }

    public function test_the_dashboard_is_not_reachable_without_signing_in(): void
    {
        $this->get('/')->assertRedirect(route('login'));
    }

    public function test_the_login_screen_renders(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Sign in');
    }

    public function test_valid_credentials_sign_the_operator_in(): void
    {
        $user = $this->operator();

        $this->post(route('login'), [
            'email' => $user->email,
            'password' => 'correct-horse-battery',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);
    }

    public function test_invalid_credentials_are_rejected_without_revealing_which_field_was_wrong(): void
    {
        $user = $this->operator();

        $response = $this->from(route('login'))->post(route('login'), [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->assertSame(
            'Those credentials do not match our records.',
            session('errors')->first('email'),
        );
    }

    public function test_repeated_failures_lock_the_account_out(): void
    {
        $user = $this->operator();
        $attempts = (int) config('pocketops.security.max_login_attempts');

        for ($i = 0; $i < $attempts; $i++) {
            $this->post(route('login'), [
                'email' => $user->email,
                'password' => 'wrong-password',
            ]);
        }

        // The correct password must not get through while the lockout stands,
        // otherwise the throttle only slows down the guesses that fail.
        $this->from(route('login'))->post(route('login'), [
            'email' => $user->email,
            'password' => 'correct-horse-battery',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertStringContainsString('Too many attempts', session('errors')->first('email'));
    }

    public function test_an_authenticated_operator_sees_the_dashboard(): void
    {
        $this->actingAs($this->operator())
            ->get('/')
            ->assertOk()
            ->assertSee('Capabilities')
            ->assertSee('Platform');
    }

    public function test_signing_out_clears_the_session(): void
    {
        $this->actingAs($this->operator())
            ->post(route('logout'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    private function operator(): User
    {
        return User::factory()->create([
            'email' => 'operator@example.test',
            'password' => 'correct-horse-battery',
        ]);
    }
}
