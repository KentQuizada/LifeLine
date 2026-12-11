<?php

namespace Tests\Feature\Notifications;

use App\Http\Controllers\Api\PushSubscriptionController;
use App\Models\PushSubscription;
use App\Models\User;
use App\Support\Alerts;
use App\Support\WebPushSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use RuntimeException;
use Tests\TestCase;

/** Records pushes instead of calling the browsers' push services. */
class FakeWebPushSender extends WebPushSender
{
    /** @var list<array{ids: list<int>, payload: array}> */
    public array $sent = [];

    /** @var list<int> ids the fake push service reports as gone */
    public array $gone = [];

    public bool $fail = false;

    public function send(Collection $subscriptions, array $payload): array
    {
        if ($this->fail) {
            throw new RuntimeException('Push service down');
        }

        $this->sent[] = ['ids' => $subscriptions->pluck('id')->all(), 'payload' => $payload];

        return $this->gone;
    }
}

/** DEC-029: phone push notifications through Web Push. */
class PushNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = 'https://fcm.googleapis.com/fcm/send/abc123';

    private FakeWebPushSender $sender;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.webpush.public_key' => 'BTestPublicKey',
            'services.webpush.private_key' => 'test-private-key',
        ]);
        $this->sender = new FakeWebPushSender;
        $this->app->instance(WebPushSender::class, $this->sender);
    }

    private function subscription(string $endpoint = self::ENDPOINT): array
    {
        return ['endpoint' => $endpoint, 'keys' => ['p256dh' => 'BPublicKeyOfTheBrowser_-', 'auth' => 'authSecret123'], 'content_encoding' => 'aes128gcm'];
    }

    private function subscribe(User $user, ?array $body = null)
    {
        return $this->actingAs($user)->postJson(route('api.push.store'), $body ?? $this->subscription());
    }

    private function requester(array $attributes = []): User
    {
        return User::factory()->create(['role' => 'requester', ...$attributes]);
    }

    public function test_a_user_turns_push_on_for_this_browser(): void
    {
        $user = $this->requester();

        $this->subscribe($user)->assertCreated()->assertJson(['enabled' => true])
            ->assertSessionHas(PushSubscriptionController::SESSION_KEY, PushSubscription::hashEndpoint(self::ENDPOINT));

        $this->assertDatabaseHas('push_subscriptions', [
            'user_id' => $user->id,
            'endpoint_hash' => PushSubscription::hashEndpoint(self::ENDPOINT),
            'public_key' => 'BPublicKeyOfTheBrowser_-',
            'auth_token' => 'authSecret123',
        ]);
    }

    public function test_only_known_push_services_are_accepted(): void
    {
        $user = $this->requester();

        foreach ([
            'https://evil.example.com/push',
            'https://localhost/push',
            'https://127.0.0.1/push',
            'https://fcm.googleapis.com:8443/fcm/send/x',
            'https://fcm.googleapis.com.evil.com/x',
            'https://notify.windows.com.evil.com/x',
            'http://fcm.googleapis.com/fcm/send/x',
        ] as $endpoint) {
            $this->subscribe($user, $this->subscription($endpoint))->assertUnprocessable();
        }

        $this->assertSame(0, PushSubscription::count());
    }

    public function test_the_main_browser_push_services_are_allowed(): void
    {
        foreach ([
            'https://fcm.googleapis.com/fcm/send/x',
            'https://updates.push.services.mozilla.com/wpush/v2/x',
            'https://web.push.apple.com/x',
            'https://api.push.apple.com/x',
            'https://wns2-par02p.notify.windows.com/w/?token=x',
        ] as $endpoint) {
            $this->assertTrue(PushSubscription::isAllowedEndpoint($endpoint), $endpoint);
        }
    }

    public function test_bad_keys_are_refused(): void
    {
        $body = $this->subscription();
        $body['keys']['auth'] = '<script>';

        $this->subscribe($this->requester(), $body)->assertUnprocessable()->assertJsonValidationErrors('keys.auth');
    }

    public function test_a_shared_device_moves_to_the_user_who_subscribed_last(): void
    {
        $first = $this->requester();
        $second = User::factory()->create(['role' => 'donor']);

        $this->subscribe($first);
        $this->subscribe($second);

        $this->assertSame(1, PushSubscription::count());
        $this->assertSame($second->id, PushSubscription::first()->user_id);
    }

    public function test_only_the_newest_devices_are_kept(): void
    {
        $user = $this->requester();

        for ($i = 1; $i <= PushSubscription::MAX_PER_USER + 2; $i++) {
            $this->travel(1)->minutes();
            $this->subscribe($user, $this->subscription(self::ENDPOINT.$i))->assertCreated();
        }

        $this->assertSame(PushSubscription::MAX_PER_USER, $user->pushSubscriptions()->count());
        $this->assertFalse($user->pushSubscriptions()->where('endpoint_hash', PushSubscription::hashEndpoint(self::ENDPOINT.'1'))->exists());
        $this->assertTrue($user->pushSubscriptions()->where('endpoint_hash', PushSubscription::hashEndpoint(self::ENDPOINT.'12'))->exists());
    }

    public function test_a_user_turns_push_off(): void
    {
        $user = $this->requester();
        $this->subscribe($user);

        $this->actingAs($user)->deleteJson(route('api.push.destroy'), ['endpoint' => self::ENDPOINT])
            ->assertOk()->assertJson(['enabled' => false]);

        $this->assertSame(0, PushSubscription::count());
    }

    public function test_a_user_cannot_remove_someone_elses_device(): void
    {
        $owner = $this->requester();
        $this->subscribe($owner);

        $this->actingAs($this->requester())->deleteJson(route('api.push.destroy'), ['endpoint' => self::ENDPOINT])->assertOk();

        $this->assertSame(1, PushSubscription::count());
    }

    public function test_guests_and_admins_cannot_subscribe(): void
    {
        $this->postJson(route('api.push.store'), $this->subscription())->assertUnauthorized();

        $this->subscribe(User::factory()->create(['role' => 'admin']))->assertForbidden();

        $this->assertSame(0, PushSubscription::count());
    }

    public function test_logging_out_stops_push_to_this_browser(): void
    {
        $user = $this->requester();
        $this->subscribe($user);

        $this->post(route('logout'))->assertRedirect(route('login'));

        $this->assertSame(0, PushSubscription::count());
    }

    public function test_an_alert_is_pushed_to_each_device_with_a_link_to_it(): void
    {
        $user = $this->requester();
        $this->subscribe($user);
        $this->subscribe($user, $this->subscription('https://updates.push.services.mozilla.com/wpush/v2/x'));

        Alerts::send($user, 'Donor match found!', 'Ana Reyes accepted your request.');

        $this->assertCount(1, $this->sender->sent);
        $push = $this->sender->sent[0];
        $this->assertCount(2, $push['ids']);
        $this->assertSame('Donor match found!', $push['payload']['title']);
        $this->assertSame('Ana Reyes accepted your request.', $push['payload']['body']);

        $alert = $user->notifications()->latest('id')->first();
        $this->assertSame(route('alerts.open', $alert->id), $push['payload']['url']);
        $this->assertSame('alert-'.$alert->id, $push['payload']['tag']);
    }

    public function test_no_push_when_the_user_turned_notifications_off(): void
    {
        $user = $this->requester(['notifications_enabled' => false]);
        $this->subscribe($user);

        Alerts::send($user, 'Title', 'Message');

        $this->assertSame([], $this->sender->sent);
        $this->assertSame(1, $user->notifications()->count()); // the in-app alert is still saved
    }

    public function test_no_push_without_the_servers_key_pair(): void
    {
        $user = $this->requester();
        $this->subscribe($user);
        config(['services.webpush.private_key' => null]);

        Alerts::send($user, 'Title', 'Message');

        $this->assertSame([], $this->sender->sent);
    }

    public function test_devices_the_push_service_reports_gone_are_removed(): void
    {
        $user = $this->requester();
        $this->subscribe($user);
        $this->sender->gone = [PushSubscription::first()->id];

        Alerts::send($user, 'Title', 'Message');

        $this->assertSame(0, PushSubscription::count());
    }

    public function test_a_push_failure_never_stops_the_alert(): void
    {
        $user = $this->requester();
        $this->subscribe($user);
        $this->sender->fail = true;

        Alerts::send($user, 'Title', 'Message');

        $this->assertSame(1, $user->notifications()->count());
        $this->assertSame(1, PushSubscription::count());
    }

    public function test_the_real_sender_encrypts_signs_and_reports_gone_devices(): void
    {
        // Real keys; on Windows PHP needs OPENSSL_CONF for EC keys (docs/deployment.md), Linux does not.
        $server = @openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        if ($server === false) {
            $this->markTestSkipped('This PHP cannot create EC keys (set OPENSSL_CONF on Windows).');
        }
        $keys = \Minishlink\WebPush\VAPID::createVapidKeys();
        config(['services.webpush.public_key' => $keys['publicKey'], 'services.webpush.private_key' => $keys['privateKey']]);

        // A browser's own key pair, as PushManager.subscribe() would give.
        $browser = openssl_pkey_get_details(openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]))['ec'];
        $p256dh = \Base64Url\Base64Url::encode("\x04".str_pad($browser['x'], 32, "\0", STR_PAD_LEFT).str_pad($browser['y'], 32, "\0", STR_PAD_LEFT));

        $user = $this->requester();
        $alive = $user->pushSubscriptions()->create([
            'endpoint' => self::ENDPOINT, 'endpoint_hash' => PushSubscription::hashEndpoint(self::ENDPOINT),
            'public_key' => $p256dh, 'auth_token' => \Base64Url\Base64Url::encode(random_bytes(16)),
        ]);
        $goneEndpoint = 'https://updates.push.services.mozilla.com/wpush/v2/gone';
        $gone = $user->pushSubscriptions()->create([
            'endpoint' => $goneEndpoint, 'endpoint_hash' => PushSubscription::hashEndpoint($goneEndpoint),
            'public_key' => $p256dh, 'auth_token' => \Base64Url\Base64Url::encode(random_bytes(16)),
        ]);

        $requests = [];
        $mock = new \GuzzleHttp\Handler\MockHandler([
            new \GuzzleHttp\Psr7\Response(201),
            new \GuzzleHttp\Psr7\Response(410),
        ]);
        $stack = \GuzzleHttp\HandlerStack::create($mock);
        $stack->push(\GuzzleHttp\Middleware::history($requests));

        $result = (new WebPushSender(['handler' => $stack]))->send(
            $user->pushSubscriptions()->orderBy('id')->get(),
            ['title' => 'Donor match found!', 'body' => 'Hello', 'url' => 'https://lifeline.test/alerts/1'],
        );

        $this->assertSame([$gone->id], $result);
        $this->assertCount(2, $requests);
        $sent = $requests[0]['request'];
        $this->assertSame(self::ENDPOINT, (string) $sent->getUri());
        $this->assertStringStartsWith('vapid t=', $sent->getHeaderLine('Authorization'));
        $this->assertSame('aes128gcm', $sent->getHeaderLine('Content-Encoding'));
        $this->assertSame('high', $sent->getHeaderLine('Urgency'));
        $this->assertStringNotContainsString('Donor match found!', (string) $sent->getBody()); // encrypted
        $this->assertNotNull($alive->fresh());
    }

    public function test_the_push_card_and_script_show_for_donors_and_requesters(): void
    {
        $user = $this->requester();

        $this->actingAs($user)->get(route('alerts.index'))
            ->assertOk()
            ->assertSee('Phone notifications')
            ->assertSee('js/push.js', false)
            ->assertSee('data-key="BTestPublicKey"', false)
            ->assertSee('data-synced="0"', false);

        $this->actingAs($user)->get(route('profile.edit'))->assertOk()->assertSee('Phone notifications');
    }

    public function test_the_push_card_is_hidden_without_the_key_pair(): void
    {
        config(['services.webpush.public_key' => null]);

        $this->actingAs($this->requester())->get(route('alerts.index'))
            ->assertOk()
            ->assertDontSee('Phone notifications')
            ->assertDontSee('js/push.js', false);
    }
}
