<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Api\PushSubscriptionController;
use App\Http\Controllers\Controller;
use App\Support\MobileNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Design B4: one form for every role, by email or mobile number. */
class LoginController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    public function create(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'login' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        $login = trim($request->input('login'));
        $credentials = str_contains($login, '@')
            ? ['email' => Str::lower($login)] // emails are saved in lower case at registration
            : ['mobile_number' => MobileNumber::normalize($login) ?? $login];

        // Keyed on the normalized login, so "+63…" and "09…" share one counter.
        $throttleKey = Str::lower((string) current($credentials)).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            throw ValidationException::withMessages([
                'login' => "Too many login attempts. Try again in {$seconds} seconds.",
            ]);
        }

        if (! Auth::attempt($credentials + ['password' => $request->input('password')])) {
            RateLimiter::hit($throttleKey);

            // Same message for unknown accounts and wrong passwords: no account enumeration.
            throw ValidationException::withMessages([
                'login' => 'These credentials do not match our records.',
            ]);
        }

        RateLimiter::clear($throttleKey);
        $request->session()->regenerate();

        return redirect()->intended(route('home'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        // DEC-029: this browser stops getting the account's push alerts (push.js turns them on again at
        // the next login on this device, if the user had them on).
        if ($hash = $request->session()->get(PushSubscriptionController::SESSION_KEY)) {
            $request->user()?->pushSubscriptions()->where('endpoint_hash', $hash)->delete();
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'You have been logged out.');
    }
}
