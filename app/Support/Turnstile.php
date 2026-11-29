<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Cloudflare Turnstile, the invisible CAPTCHA on the sign-up form. Off until both keys are set, so local
 * development and tests need nothing. https://developers.cloudflare.com/turnstile/get-started/server-side-validation/
 */
class Turnstile
{
    private const VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    public function enabled(): bool
    {
        return filled(config('services.turnstile.site_key')) && filled(config('services.turnstile.secret_key'));
    }

    public function siteKey(): ?string
    {
        return config('services.turnstile.site_key');
    }

    /**
     * True when Cloudflare confirms the token. If Cloudflare cannot be reached the sign-up goes through (and is
     * logged): the honeypot, the time trap and the rate limit still apply, and real people are never locked out.
     */
    public function verify(?string $token, ?string $ip): bool
    {
        if (! $this->enabled()) {
            return true;
        }

        if (blank($token)) {
            return false;
        }

        try {
            $response = Http::asForm()->timeout(5)->post(self::VERIFY_URL, array_filter([
                'secret' => config('services.turnstile.secret_key'),
                'response' => $token,
                'remoteip' => $ip,
            ]));
        } catch (Throwable $e) {
            Log::warning('Turnstile could not be reached, sign-up allowed', ['error' => $e->getMessage()]);

            return true;
        }

        if ($response->serverError()) {
            Log::warning('Turnstile returned a server error, sign-up allowed', ['status' => $response->status()]);

            return true;
        }

        if ($response->json('success') === true) {
            return true;
        }

        Log::info('Turnstile rejected a sign-up', ['errors' => $response->json('error-codes'), 'ip' => $ip]);

        return false;
    }
}
