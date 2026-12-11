<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\EmailTypo;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class EmailVerificationController extends Controller
{
    public function notice(Request $request): View|RedirectResponse
    {
        return $request->user()->hasVerifiedEmail()
            ? redirect()->route('home')
            : view('auth.verify-email');
    }

    // EmailVerificationRequest rejects (403) a link whose id or email hash is not the logged-in user's.
    public function verify(EmailVerificationRequest $request): RedirectResponse
    {
        $request->fulfill();

        return redirect()->route('home')->with('status', 'Your email address is verified.');
    }

    /**
     * The 6-digit code from the email. Each try is counted in the database before the code is checked,
     * in one conditional UPDATE, so even many tries sent at once cannot get past the limit.
     */
    public function verifyCode(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return redirect()->route('home');
        }

        if (is_string($request->input('code'))) {
            $request->merge(['code' => preg_replace('/\D/', '', $request->input('code'))]);
        }

        $code = $request->validate(
            ['code' => ['required', 'digits:6']],
            ['code.required' => 'Enter the 6-digit code from the email.', 'code.digits' => 'The code has 6 digits.'],
        )['code'];

        if ($user->email_code === null || $user->email_code_expires_at?->isPast()) {
            return $this->codeError('This code has expired. Click "Send a new code" below.');
        }

        $tryCounted = User::whereKey($user->id)
            ->where('email_code_attempts', '<', config('lifeline.email_code_max_attempts'))
            ->increment('email_code_attempts');

        if ($tryCounted === 0) {
            return $this->codeError('Too many wrong codes. Click "Send a new code" below.');
        }

        if (! Hash::check($code, $user->email_code)) {
            return $this->codeError('That code is not right. Check the latest LifeLine email and try again.');
        }

        $user->markEmailAsVerified();
        event(new Verified($user));

        return redirect()->route('home')->with('status', 'Your email address is verified.');
    }

    private function codeError(string $message): RedirectResponse
    {
        return back()->withErrors(['code' => $message]);
    }

    public function send(Request $request): RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->route('home');
        }

        $request->user()->sendEmailVerificationNotification();

        return back()->with('status', 'A new code and link have been sent to your email address.');
    }

    /**
     * Someone who typed a wrong address at sign-up never gets the link and cannot register again
     * (the mobile number is taken), so a not-yet-verified user may correct the address here.
     */
    public function updateEmail(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return redirect()->route('home');
        }

        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower(trim($request->input('email')))]);
        }

        $email = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255', EmailTypo::rule(),
                Rule::unique('users', 'email')->ignore($user->id)],
        ])['email'];

        $user->forceFill(['email' => $email, 'email_verified_at' => null])->save();
        $user->sendEmailVerificationNotification();

        return back()->with('status', "Email address changed. A new code and link have been sent to {$email}.");
    }
}
