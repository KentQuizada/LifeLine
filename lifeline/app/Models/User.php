<?php

namespace App\Models;

use App\Notifications\VerifyEmailCode;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\RoutesNotifications;
use Illuminate\Support\Facades\Hash;

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    // RoutesNotifications (not Notifiable): LifeLine has its own notifications table and model.
    use RoutesNotifications;

    // role is deliberately not fillable: only seeders/admin code may set it.
    protected $fillable = [
        'first_name',
        'last_name',
        'email',
        'mobile_number',
        'password',
        'notifications_enabled',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'email_code',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'email_code_expires_at' => 'datetime',
            'password' => 'hashed',
            'notifications_enabled' => 'boolean',
            'privacy_consent_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
        ];
    }

    /**
     * Sign-up, Resend and "Change it" all come here: each makes a fresh 6-digit code (the old one stops
     * working, wrong tries start again from zero) and emails it together with the verification link.
     */
    public function sendEmailVerificationNotification(): void
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        $this->forceFill([
            'email_code' => Hash::make($code),
            'email_code_expires_at' => now()->addMinutes(config('lifeline.email_code_minutes')),
            'email_code_attempts' => 0,
        ])->save();

        $this->notify(new VerifyEmailCode($code));
    }

    // Verifying by link or by code also clears any code still waiting.
    public function markEmailAsVerified(): bool
    {
        return $this->forceFill([
            'email_verified_at' => $this->freshTimestamp(),
            'email_code' => null,
            'email_code_expires_at' => null,
            'email_code_attempts' => 0,
        ])->save();
    }

    public function donor(): HasOne
    {
        return $this->hasOne(Donor::class);
    }

    public function administrator(): HasOne
    {
        return $this->hasOne(Administrator::class);
    }

    public function bloodRequests(): HasMany
    {
        return $this->hasMany(BloodRequest::class, 'requester_id');
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class);
    }

    /** Browsers and phones that turned on push notifications (DEC-029). */
    public function pushSubscriptions(): HasMany
    {
        return $this->hasMany(PushSubscription::class);
    }
}
