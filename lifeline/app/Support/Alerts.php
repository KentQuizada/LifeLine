<?php

namespace App\Support;

use App\Models\BloodRequest;
use App\Models\DonorMatch;
use App\Models\Notification;
use App\Models\PushSubscription;
use App\Models\User;
use App\Notifications\LifeLineAlert;
use Throwable;

/**
 * Emergency notifications (M2.5, DEC-005, DEC-011): an in-app alert for every event, plus an email
 * when the user keeps email notifications on. A failure is logged and never stops the action that
 * caused it (Notifications invariant). The models call these after their database changes are saved.
 */
final class Alerts
{
    /** A matching run added this donor to a request. */
    public static function newMatch(DonorMatch $match): void
    {
        $request = $match->bloodRequest;
        $hospital = $request->hospital;

        // No distance for a donor without a shared location (DEC-026).
        $distance = $match->distance_km === null ? '' : ' ('.$match->distanceLabel(' from you').')';

        self::send(
            $match->donor->user,
            ucfirst($request->urgency)." request: {$request->blood_type} blood needed",
            "{$hospital->name} needs {$request->units} unit(s) of {$request->blood_type} blood{$distance}. "
                .'Open Requests for you to accept or decline.',
            $request,
        );
    }

    /**
     * A donor accepted: the requester can now see the donor's contact details (DEC-004) and when the
     * donor will be at the hospital (DEC-028).
     */
    public static function donorAccepted(DonorMatch $match): void
    {
        $request = $match->bloodRequest;
        $donor = $match->donor->user;
        $when = $match->donate_at ? ' on '.$match->donateAtLabel() : '';

        self::send(
            $request->requester,
            'Donor match found!',
            "{$donor->first_name} {$donor->last_name} accepted your request {$request->reference_number} "
                ."and will donate at {$request->hospital->name}{$when}. Contact info is shared on the request page.",
            $request,
        );
    }

    /** An accepted donor changed when they will donate (DEC-028). */
    public static function donationRescheduled(DonorMatch $match): void
    {
        $request = $match->bloodRequest;
        $donor = $match->donor->user;

        self::send(
            $request->requester,
            'Donation time changed',
            "{$donor->first_name} {$donor->last_name} will now donate for request {$request->reference_number} "
                ."on {$match->donateAtLabel()} at {$request->hospital->name}.",
            $request,
        );
    }

    /**
     * After a status change: tell the requester when someone else changed it (e.g. an admin), and tell
     * donors still waiting or accepted when the request closes. donor_found is covered by donorAccepted().
     */
    public static function statusChanged(BloodRequest $request, string $newStatus, ?User $changedBy): void
    {
        // donor_found is covered by donorAccepted(); back to open only happens through donorWithdrew().
        if (in_array($newStatus, ['donor_found', 'open'], true)) {
            return;
        }

        $label = BloodRequest::STATUS_LABELS[$newStatus];

        if ($changedBy?->id !== $request->requester_id) {
            self::send(
                $request->requester,
                "Request {$request->reference_number}: {$label}",
                "The status of your request {$request->reference_number} is now \"{$label}\".",
                $request,
            );
        }

        if (in_array($newStatus, BloodRequest::LOOKING_FOR_DONORS, true)) {
            return;
        }

        $request->matches()
            ->whereIn('status', ['notified', 'accepted'])
            ->with('donor.user')
            ->get()
            ->each(fn (DonorMatch $match) => self::send(
                $match->donor->user,
                "Request {$request->reference_number} is closed",
                "The {$request->blood_type} request at {$request->hospital->name} is now \"{$label}\". "
                    .'No action is needed. Thank you for helping.',
                $request,
            ));
    }

    /** An accepted donor withdrew (DEC-022): the requester should not count on them any more. */
    public static function donorWithdrew(DonorMatch $match): void
    {
        $request = $match->bloodRequest->refresh();
        $donor = $match->donor->user;

        self::send(
            $request->requester,
            'A donor withdrew',
            "{$donor->first_name} {$donor->last_name} can no longer donate for request {$request->reference_number}. "
                .($request->status === 'open'
                    ? 'Your request is looking for donors again; use "Find more donors" on the request page.'
                    : 'Other donors who accepted are still listed on the request page.'),
            $request,
        );
    }

    /** The requester recorded the donor's donation (DEC-022): thank the donor. */
    public static function donationRecorded(DonorMatch $match): void
    {
        $request = $match->bloodRequest;

        self::send(
            $match->donor->user,
            'Thank you for donating!',
            "Your donation for request {$request->reference_number} at {$request->hospital->name} was recorded in your donation history.",
            $request,
        );
    }

    /** A push to each browser or phone where the user turned push on (DEC-029). Never throws. */
    private static function push(User $user, string $title, string $message, ?Notification $alert): void
    {
        if (! WebPushSender::configured()) {
            return;
        }

        try {
            $subscriptions = $user->pushSubscriptions()->get();

            if ($subscriptions->isEmpty()) {
                return;
            }

            $gone = app(WebPushSender::class)->send($subscriptions, [
                'title' => mb_substr($title, 0, 150),
                'body' => mb_substr($message, 0, 300),
                // Opening the alert marks it read, like a tap in the Alerts tab.
                'url' => $alert ? route('alerts.open', $alert->id) : route('alerts.index'),
                'tag' => $alert ? 'alert-'.$alert->id : 'lifeline',
            ]);

            if ($gone !== []) {
                PushSubscription::whereKey($gone)->delete();
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /** Reserved test domains (RFC 2606/6761) that never receive mail: *.test, example.com, *.invalid... */
    public static function isTestAddress(string $email): bool
    {
        $domain = strtolower(substr(strrchr($email, '@') ?: '', 1));

        return (bool) preg_match('/(^|\.)(test|example|invalid|localhost)$|(^|\.)example\.(com|net|org)$/', $domain);
    }

    public static function send(User $user, string $title, string $message, ?BloodRequest $request = null): void
    {
        $alert = null;

        try {
            $alert = Notification::create([
                'user_id' => $user->id,
                'blood_request_id' => $request?->id,
                'title' => mb_substr($title, 0, 150),
                'message' => mb_substr($message, 0, 500),
            ]);
        } catch (Throwable $exception) {
            report($exception);
        }

        // Users who turned notifications off get in-app alerts only (Notifications invariant).
        if (! $user->notifications_enabled || ! $user->hasVerifiedEmail()) {
            return;
        }

        // Phone push first: it reaches the user fastest (DEC-029).
        self::push($user, $title, $message, $alert);

        // Made-up demo addresses only bounce (see config/lifeline.php).
        if (config('lifeline.skip_email_to_test_domains') && self::isTestAddress($user->email)) {
            return;
        }

        try {
            $user->notify(new LifeLineAlert($title, $message));
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
