<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\HtmlString;

/**
 * The verification email: a 6-digit code to type on the "Check your email" page, plus the usual link as a
 * fallback. Gmail turns off the links of an email it puts in Spam, but it cannot hide the code, which is
 * also in the subject so it shows in the inbox list and on a phone's notification.
 */
class VerifyEmailCode extends VerifyEmail
{
    public function __construct(public readonly string $code) {}

    public function toMail($notifiable): MailMessage
    {
        $minutes = config('lifeline.email_code_minutes');

        return (new MailMessage)
            ->subject("{$this->code} is your LifeLine verification code")
            ->greeting('Verify your email address')
            ->line('Enter this code on the LifeLine "Check your email" page:')
            ->line(new HtmlString(
                '<p style="font-size:32px;font-weight:bold;letter-spacing:8px;text-align:center;margin:16px 0;">'
                .e($this->code).'</p>'
            ))
            ->line("The code works for {$minutes} minutes. Do not share it with anyone.")
            ->line('Or click the button below while signed in to LifeLine:')
            ->action('Verify Email Address', $this->verificationUrl($notifiable))
            ->line('If you did not create a LifeLine account, ignore this email.');
    }
}
