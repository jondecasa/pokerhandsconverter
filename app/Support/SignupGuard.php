<?php

namespace App\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Cheap bot filters for the sign-up form that real people never notice: a hidden field only bots fill in
 * (honeypot), and a signed timestamp of when the form was shown, so a form posted faster than a human could type
 * it — or posted without ever loading the page — is refused. Cloudflare Turnstile runs on top of this.
 */
class SignupGuard
{
    /** Hidden input that must stay empty. Named like a real field so form-filling bots take the bait. */
    public const HONEYPOT = 'website';

    /** Encrypted Unix time of when the form was rendered. */
    public const STARTED = 'form_started';

    public const MIN_SECONDS = 2;

    public function __construct(private readonly Turnstile $turnstile) {}

    public static function stamp(?Carbon $at = null): string
    {
        return Crypt::encryptString((string) ($at ?? now())->getTimestamp());
    }

    /** @throws ValidationException */
    public function check(Request $request): void
    {
        if (filled($request->input(self::HONEYPOT))) {
            $this->reject($request, 'honeypot');
        }

        $started = $this->startedAt($request->input(self::STARTED));
        if ($started === null) {
            $this->reject($request, 'missing or tampered timestamp');
        }

        if (now()->getTimestamp() - $started < self::MIN_SECONDS) {
            $this->reject($request, 'submitted too fast', __('That was quick! Please wait a moment and try again.'));
        }

        if (! $this->turnstile->verify($request->input('cf-turnstile-response'), $request->ip())) {
            throw ValidationException::withMessages([
                'captcha' => __('Please complete the security check and try again.'),
            ]);
        }
    }

    private function startedAt(mixed $value): ?int
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            $time = Crypt::decryptString($value);
        } catch (DecryptException) {
            return null;
        }

        return ctype_digit($time) ? (int) $time : null;
    }

    /** @throws ValidationException */
    private function reject(Request $request, string $why, ?string $message = null): never
    {
        Log::info('Sign-up blocked by the bot filter', ['reason' => $why, 'ip' => $request->ip(), 'email' => $request->input('email')]);

        throw ValidationException::withMessages([
            'form' => $message ?? __('Something went wrong. Please reload the page and try again.'),
        ]);
    }
}
