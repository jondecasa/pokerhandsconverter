<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\CaptureAttribution;
use App\Models\User;
use App\Support\SignupGuard;
use App\Support\Turnstile;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RegisteredUserController extends Controller
{
    /**
     * Display the registration view.
     */
    public function create(Turnstile $turnstile): View
    {
        return view('auth.register', [
            'formStarted' => SignupGuard::stamp(),
            'turnstileKey' => $turnstile->enabled() ? $turnstile->siteKey() : null,
        ]);
    }

    /**
     * Handle an incoming registration request.
     *
     * @throws ValidationException
     */
    public function store(Request $request, SignupGuard $guard): RedirectResponse
    {
        $guard->check($request);

        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'coinpoker_id' => ['nullable', 'string', 'max:60'],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'coinpoker_id' => trim((string) $request->input('coinpoker_id')) ?: null,
            'password' => Hash::make($request->password),
            'signup_attribution' => $request->session()->get(CaptureAttribution::KEY),
        ]);

        event(new Registered($user));

        Auth::login($user);

        return redirect(route('dashboard', absolute: false));
    }
}
