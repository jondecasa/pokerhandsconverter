<?php

namespace Tests\Feature\Auth;

use App\Support\SignupGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class RegistrationProtectionTest extends TestCase
{
    use RefreshDatabase;

    /** @param  array<string, mixed>  $override */
    private function register(array $override = []): TestResponse
    {
        return $this->from('/register')->post('/register', array_merge([
            'name' => 'Ana',
            'email' => 'ana@example.com',
            'password' => 'a-long-password-1',
            'password_confirmation' => 'a-long-password-1',
            SignupGuard::STARTED => SignupGuard::stamp(now()->subSeconds(30)),
        ], $override));
    }

    private function enableTurnstile(): void
    {
        config(['services.turnstile.site_key' => '0x4AAA-site', 'services.turnstile.secret_key' => '0x4AAA-secret']);
    }

    #[Test]
    public function the_form_carries_the_honeypot_and_the_timestamp_but_no_turnstile_without_keys(): void
    {
        $this->get('/register')
            ->assertOk()
            ->assertSee('name="website"', false)
            ->assertSee('name="form_started"', false)
            ->assertDontSee('challenges.cloudflare.com');
    }

    #[Test]
    public function a_filled_honeypot_is_refused(): void
    {
        $this->register(['website' => 'http://spam.example'])->assertRedirect('/register')->assertSessionHasErrors('form');

        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    #[Test]
    public function a_form_posted_too_fast_is_refused(): void
    {
        $this->register([SignupGuard::STARTED => SignupGuard::stamp(now())])->assertSessionHasErrors('form');

        $this->assertGuest();
    }

    #[Test]
    public function a_missing_or_forged_timestamp_is_refused(): void
    {
        $this->register([SignupGuard::STARTED => null])->assertSessionHasErrors('form');
        $this->register([SignupGuard::STARTED => (string) now()->subMinute()->timestamp])->assertSessionHasErrors('form');

        $this->assertDatabaseCount('users', 0);
    }

    #[Test]
    public function turnstile_shows_on_the_form_when_configured(): void
    {
        $this->enableTurnstile();

        $this->get('/register')
            ->assertSee('data-sitekey="0x4AAA-site"', false)
            ->assertSee('https://challenges.cloudflare.com/turnstile/v0/api.js', false);
    }

    #[Test]
    public function a_sign_up_passes_when_turnstile_confirms_the_token(): void
    {
        $this->enableTurnstile();
        Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => true])]);

        $this->register(['cf-turnstile-response' => 'token-ok'])->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticated();
        Http::assertSent(fn (Request $request) => $request['secret'] === '0x4AAA-secret' && $request['response'] === 'token-ok');
    }

    #[Test]
    public function a_sign_up_is_refused_when_turnstile_rejects_or_the_token_is_missing(): void
    {
        $this->enableTurnstile();
        Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => false, 'error-codes' => ['invalid-input-response']])]);

        $this->register(['cf-turnstile-response' => 'bad'])->assertSessionHasErrors('captcha');
        $this->register()->assertSessionHasErrors('captcha');

        $this->assertGuest();
        Http::assertSentCount(1);
    }

    #[Test]
    public function a_cloudflare_outage_does_not_lock_people_out(): void
    {
        $this->enableTurnstile();
        Http::fake(['challenges.cloudflare.com/*' => Http::response('down', 503)]);

        $this->register(['cf-turnstile-response' => 'token'])->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticated();
    }

    #[Test]
    public function sign_ups_are_rate_limited_per_ip(): void
    {
        foreach (range(1, 5) as $i) {
            $this->register(['email' => 'not-an-email'])->assertSessionHasErrors('email');
        }

        $this->register()->assertStatus(429);
    }
}
