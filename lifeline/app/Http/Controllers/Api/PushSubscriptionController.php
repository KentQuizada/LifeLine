<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PushSubscription;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Turns phone push notifications on or off for the signed-in user's current browser (DEC-029), used by
 * public/js/push.js. Login session plus the X-CSRF-TOKEN header (DEC-015).
 */
class PushSubscriptionController extends Controller
{
    /** Session key: the endpoint hash this login registered, removed again at logout. */
    public const SESSION_KEY = 'push_endpoint_hash';

    /** Save (or move to this user) the browser's push subscription. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'endpoint' => ['required', 'string', 'url:https', 'max:2048'],
            'keys.p256dh' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9_-]+={0,2}$/'],
            'keys.auth' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9_-]+={0,2}$/'],
            'content_encoding' => ['nullable', 'string', 'in:aes128gcm,aesgcm'],
        ]);

        if (! PushSubscription::isAllowedEndpoint($data['endpoint'])) {
            return response()->json(['message' => 'This browser\'s push service is not supported.'], 422);
        }

        $user = $request->user();
        $hash = PushSubscription::hashEndpoint($data['endpoint']);

        DB::transaction(function () use ($user, $data, $hash) {
            // A device used by someone else before now gets this user's alerts only.
            PushSubscription::updateOrCreate(['endpoint_hash' => $hash], [
                'user_id' => $user->id,
                'endpoint' => $data['endpoint'],
                'public_key' => $data['keys']['p256dh'],
                'auth_token' => $data['keys']['auth'],
                'content_encoding' => $data['content_encoding'] ?? 'aes128gcm',
            ])->touch();

            // Keep only the newest devices.
            $user->pushSubscriptions()
                ->orderByDesc('updated_at')
                ->orderByDesc('id')
                ->skip(PushSubscription::MAX_PER_USER)
                ->take(PHP_INT_MAX)
                ->pluck('id')
                ->whenNotEmpty(fn ($ids) => PushSubscription::whereKey($ids)->delete());
        });

        $request->session()->put(self::SESSION_KEY, $hash);

        return response()->json(['enabled' => true], 201);
    }

    /** Turn push off for this browser. */
    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate(['endpoint' => ['required', 'string', 'max:2048']]);

        $request->user()->pushSubscriptions()
            ->where('endpoint_hash', PushSubscription::hashEndpoint($data['endpoint']))
            ->delete();

        $request->session()->forget(self::SESSION_KEY);

        return response()->json(['enabled' => false]);
    }
}
