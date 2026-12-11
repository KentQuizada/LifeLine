<?php

namespace App\Support;

use App\Models\PushSubscription;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

/**
 * Sends phone push notifications through the browsers' push services (DEC-029). Sent right away, with a
 * short timeout, like the alert emails (no queue worker, DEC-001). Tests swap in a fake through the
 * container. The payload is encrypted for each device; the push service cannot read it.
 */
class WebPushSender
{
    /** Seconds to wait for a push service before giving up. */
    private const TIMEOUT = 5;

    /** How long a push service keeps a message for a phone that is off (seconds). */
    private const TTL = 6 * 3600;

    /** @param  array  $clientOptions  extra Guzzle options (tests pass a mock handler) */
    public function __construct(private readonly array $clientOptions = []) {}

    /** Push is on only when this app's key pair is set. */
    public static function configured(): bool
    {
        return filled(config('services.webpush.public_key')) && filled(config('services.webpush.private_key'));
    }

    /**
     * Sends one message to each subscription.
     *
     * @param  Collection<int, PushSubscription>  $subscriptions
     * @param  array{title: string, body: string, url: string, tag?: string}  $payload
     * @return list<int> ids of subscriptions the push service says are gone (to delete)
     */
    public function send(Collection $subscriptions, array $payload): array
    {
        $webPush = new WebPush([
            'VAPID' => [
                'subject' => config('services.webpush.subject'),
                'publicKey' => config('services.webpush.public_key'),
                'privateKey' => config('services.webpush.private_key'),
            ],
        ], ['TTL' => self::TTL, 'urgency' => 'high'], self::TIMEOUT, $this->clientOptions);

        $byEndpoint = [];
        foreach ($subscriptions as $subscription) {
            $byEndpoint[$subscription->endpoint] = $subscription->id;
            $webPush->queueNotification(new Subscription(
                $subscription->endpoint,
                $subscription->public_key,
                $subscription->auth_token,
                $subscription->content_encoding,
            ), json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }

        $gone = [];
        foreach ($webPush->flush() as $report) {
            if ($report->isSubscriptionExpired()) {
                $gone[] = $byEndpoint[$report->getEndpoint()] ?? null;
            } elseif (! $report->isSuccess()) {
                // The endpoint is left out of the log (the reason text quotes it): it works like a password
                // for that device.
                Log::warning('Push notification not delivered.', [
                    'status' => $report->getResponse()?->getStatusCode(),
                    'reason' => preg_replace('~https?://\S+~', '[push endpoint]', $report->getReason()),
                ]);
            }
        }

        return array_values(array_filter($gone));
    }
}
