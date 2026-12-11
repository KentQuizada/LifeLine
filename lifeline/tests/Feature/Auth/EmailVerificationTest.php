<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\VerifyEmailCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    private function verificationUrl(User $user, ?string $hash = null): string
    {
        return URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
            'id' => $user->id,
            'hash' => $hash ?? sha1($user->getEmailForVerification()),
        ]);
    }

    public function test_unverified_user_is_blocked_from_the_app(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->get('/home')->assertRedirect(route('verification.notice'));
    }

    public function test_verification_notice_is_shown_to_unverified_user(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'juan@example.test']);

        $this->actingAs($user)->get('/email/verify')->assertOk()->assertSee('juan@example.test');
    }

    public function test_verified_user_skips_the_notice(): void
    {
        $this->actingAs(User::factory()->create())->get('/email/verify')->assertRedirect(route('home'));
    }

    public function test_valid_link_verifies_the_email(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->get($this->verificationUrl($user))->assertRedirect(route('home'));

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_link_with_wrong_hash_is_rejected(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)
            ->get($this->verificationUrl($user, sha1('someone-else@example.test')))
            ->assertForbidden();

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_link_for_another_user_is_rejected(): void
    {
        $user = User::factory()->unverified()->create();
        $other = User::factory()->unverified()->create();

        $this->actingAs($user)->get($this->verificationUrl($other))->assertForbidden();

        $this->assertFalse($other->fresh()->hasVerifiedEmail());
    }

    public function test_unsigned_link_is_rejected(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)
            ->get('/email/verify/'.$user->id.'/'.sha1($user->email))
            ->assertForbidden();

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_verification_email_can_be_resent(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->post('/email/verification-notification')->assertSessionHas('status');

        Notification::assertSentTo($user, VerifyEmailCode::class);
    }

    public function test_unverified_user_can_correct_a_mistyped_email(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create(['email' => 'juan@gmail.con']);

        $this->actingAs($user)
            ->from('/email/verify')
            ->put('/email/verify/address', ['email' => ' Juan@Gmail.com '])
            ->assertRedirect('/email/verify')
            ->assertSessionHas('status');

        $this->assertSame('juan@gmail.com', $user->fresh()->email);
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
        Notification::assertSentTo($user, VerifyEmailCode::class);
    }

    public function test_corrected_email_must_be_free_and_not_a_typo(): void
    {
        Notification::fake();
        User::factory()->create(['email' => 'taken@example.test']);
        $user = User::factory()->unverified()->create(['email' => 'juan@gmail.con']);

        $this->actingAs($user)->put('/email/verify/address', ['email' => 'taken@example.test'])
            ->assertSessionHasErrors('email');
        $this->actingAs($user)->put('/email/verify/address', ['email' => 'juan@gmial.com'])
            ->assertSessionHasErrors(['email' => 'Check your email address. Did you mean juan@gmail.com?']);

        $this->assertSame('juan@gmail.con', $user->fresh()->email);
        Notification::assertNothingSent();
    }

    public function test_verified_user_cannot_change_the_email_here(): void
    {
        $user = User::factory()->create(['email' => 'juan@example.test']);

        $this->actingAs($user)->put('/email/verify/address', ['email' => 'other@example.test'])
            ->assertRedirect(route('home'));

        $this->assertSame('juan@example.test', $user->fresh()->email);
    }

    public function test_verify_page_offers_the_spam_tip_and_the_change_form(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->get('/email/verify')
            ->assertSee('Spam')
            ->assertSee('Wrong email address? Change it');
    }

    /** Sends a fresh verification email to the user and returns the 6-digit code in it. */
    private function sendCode(User $user): string
    {
        Notification::fake();
        $user->sendEmailVerificationNotification();

        $code = null;
        Notification::assertSentTo($user, VerifyEmailCode::class, function (VerifyEmailCode $mail) use (&$code) {
            $code = $mail->code;

            return true;
        });

        return $code;
    }

    private function wrongCode(string $code): string
    {
        return str_pad((string) (((int) $code + 1) % 1000000), 6, '0', STR_PAD_LEFT);
    }

    public function test_the_email_carries_the_code_in_the_subject_and_body_and_the_link(): void
    {
        $user = User::factory()->unverified()->create();
        $code = $this->sendCode($user);

        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        $mail = (new VerifyEmailCode($code))->toMail($user);
        $this->assertSame("{$code} is your LifeLine verification code", $mail->subject);
        $this->assertStringContainsString($code, (string) $mail->render());
        $this->assertStringContainsString('/email/verify/'.$user->id.'/', $mail->actionUrl);

        // Only a hash is stored, never the code itself.
        $this->assertNotSame($code, $user->fresh()->email_code);
        $this->assertTrue(Hash::check($code, $user->fresh()->email_code));
        $this->assertArrayNotHasKey('email_code', $user->fresh()->toArray());
    }

    public function test_the_right_code_verifies_the_email(): void
    {
        $user = User::factory()->unverified()->create();
        $code = $this->sendCode($user);

        $this->actingAs($user)->post('/email/verify/code', ['code' => $code])
            ->assertRedirect(route('home'))
            ->assertSessionHas('status', 'Your email address is verified.');

        $user->refresh();
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertNull($user->email_code);
        $this->assertNull($user->email_code_expires_at);
    }

    public function test_spaces_in_the_code_are_ignored(): void
    {
        $user = User::factory()->unverified()->create();
        $code = $this->sendCode($user);

        $this->actingAs($user)->post('/email/verify/code', ['code' => ' '.substr($code, 0, 3).' '.substr($code, 3).' '])
            ->assertRedirect(route('home'));

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_a_wrong_or_malformed_code_is_refused(): void
    {
        $user = User::factory()->unverified()->create();
        $code = $this->sendCode($user);

        $this->actingAs($user)->from('/email/verify')->post('/email/verify/code', ['code' => $this->wrongCode($code)])
            ->assertRedirect('/email/verify')
            ->assertSessionHasErrors(['code' => 'That code is not right. Check the latest LifeLine email and try again.']);
        $this->actingAs($user)->post('/email/verify/code', ['code' => '12345'])
            ->assertSessionHasErrors(['code' => 'The code has 6 digits.']);
        $this->actingAs($user)->post('/email/verify/code', ['code' => ''])
            ->assertSessionHasErrors(['code' => 'Enter the 6-digit code from the email.']);

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
        $this->assertSame(1, $user->fresh()->email_code_attempts); // malformed input does not use up a try
    }

    public function test_after_five_wrong_codes_even_the_right_one_is_refused_until_a_new_code_is_sent(): void
    {
        $user = User::factory()->unverified()->create();
        $code = $this->sendCode($user);

        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($user)->post('/email/verify/code', ['code' => $this->wrongCode($code)]);
        }

        $this->actingAs($user)->post('/email/verify/code', ['code' => $code])
            ->assertSessionHasErrors(['code' => 'Too many wrong codes. Click "Send a new code" below.']);
        $this->assertFalse($user->fresh()->hasVerifiedEmail());

        // A new code starts the count again.
        $newCode = $this->sendCode($user->refresh());
        $this->actingAs($user)->post('/email/verify/code', ['code' => $newCode])->assertRedirect(route('home'));
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_an_expired_code_is_refused(): void
    {
        $user = User::factory()->unverified()->create();
        $code = $this->sendCode($user);

        $this->travel(16)->minutes();

        $this->actingAs($user)->post('/email/verify/code', ['code' => $code])
            ->assertSessionHasErrors(['code' => 'This code has expired. Click "Send a new code" below.']);
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_sending_a_new_code_makes_the_old_one_stop_working(): void
    {
        $user = User::factory()->unverified()->create();
        $old = $this->sendCode($user);
        do {
            $new = $this->sendCode($user);
        } while ($new === $old); // one in a million: the same code twice

        $this->actingAs($user)->post('/email/verify/code', ['code' => $old])->assertSessionHasErrors('code');
        $this->actingAs($user)->post('/email/verify/code', ['code' => $new])->assertRedirect(route('home'));
    }

    public function test_one_users_code_does_not_verify_another_user(): void
    {
        $owner = User::factory()->unverified()->create();
        $other = User::factory()->unverified()->create();
        $code = $this->sendCode($owner);
        $this->sendCode($other);

        $this->actingAs($other)->post('/email/verify/code', ['code' => $code]);

        $this->assertFalse($owner->fresh()->hasVerifiedEmail());
    }

    public function test_verifying_by_link_clears_the_waiting_code(): void
    {
        $user = User::factory()->unverified()->create();
        $this->sendCode($user);

        $this->actingAs($user)->get($this->verificationUrl($user->fresh()))->assertRedirect(route('home'));

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->assertNull($user->fresh()->email_code);
    }

    public function test_a_verified_user_posting_a_code_just_goes_home(): void
    {
        $this->actingAs(User::factory()->create())->post('/email/verify/code', ['code' => '123456'])
            ->assertRedirect(route('home'));
    }

    public function test_verify_page_has_the_code_box(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->get('/email/verify')
            ->assertSee('We sent a 6-digit code to', false)
            ->assertSee('autocomplete="one-time-code"', false)
            ->assertSee('Send a new code');
    }
}
