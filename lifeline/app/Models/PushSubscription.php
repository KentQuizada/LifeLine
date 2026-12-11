<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A browser or phone that turned on push notifications for a user (DEC-029). */
class PushSubscription extends Model
{
    /** A user's newest devices that keep push; older ones are removed when another one is added. */
    public const MAX_PER_USER = 10;

    /**
     * Push services LifeLine sends to (Chrome/Android, Firefox, Safari/iPhone, Edge). The browser gives the
     * endpoint, so only these hosts are accepted: the server never posts to an address a user typed.
     */
    public const ALLOWED_HOSTS = [
        'fcm.googleapis.com',
        'android.googleapis.com',
        'updates.push.services.mozilla.com',
        'web.push.apple.com',
        '*.push.apple.com',
        '*.notify.windows.com',
    ];

    protected $fillable = ['user_id', 'endpoint', 'endpoint_hash', 'public_key', 'auth_token', 'content_encoding'];

    protected $hidden = ['endpoint', 'endpoint_hash', 'public_key', 'auth_token'];

    public static function hashEndpoint(string $endpoint): string
    {
        return hash('sha256', $endpoint);
    }

    /** True for an https URL on one of ALLOWED_HOSTS (default port only). */
    public static function isAllowedEndpoint(string $endpoint): bool
    {
        $parts = parse_url($endpoint);

        if (($parts['scheme'] ?? null) !== 'https' || isset($parts['port']) || isset($parts['user']) || empty($parts['host'])) {
            return false;
        }

        $host = strtolower($parts['host']);

        foreach (self::ALLOWED_HOSTS as $allowed) {
            if ($host === $allowed || (str_starts_with($allowed, '*.') && str_ends_with($host, substr($allowed, 1)))) {
                return true;
            }
        }

        return false;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
