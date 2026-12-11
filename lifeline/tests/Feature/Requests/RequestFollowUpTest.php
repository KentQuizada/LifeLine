<?php

namespace Tests\Feature\Requests;

use App\Models\BloodRequest;
use App\Models\Donor;
use App\Models\DonorMatch;
use App\Models\Hospital;
use App\Models\Notification;
use App\Models\RequestHistory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * DEC-032: requests that found no donor close by themselves, a closed request can be sent again,
 * an open one can be shared without the patient's name, and hospitals get Directions and Call links.
 */
class RequestFollowUpTest extends TestCase
{
    use RefreshDatabase;

    /** A request submitted $hoursAgo hours ago, with its first history row at that time. */
    private function requestFrom(int $hoursAgo, array $attributes = []): BloodRequest
    {
        $this->travelTo(now()->subHours($hoursAgo));
        $request = BloodRequest::factory()->create($attributes);
        RequestHistory::create([
            'blood_request_id' => $request->id,
            'changed_by' => $request->requester_id,
            'old_status' => null,
            'new_status' => $request->status,
            'remarks' => 'Request submitted',
        ]);
        $this->travelBack();

        return $request;
    }

    // --- Expiry ---

    public function test_an_open_request_with_no_donor_expires_after_the_set_hours(): void
    {
        config(['lifeline.request_expiry_hours' => 72]);
        $old = $this->requestFrom(73);
        $recent = $this->requestFrom(10);

        $this->assertSame(1, BloodRequest::expireStale());

        $this->assertSame('expired', $old->fresh()->status);
        $this->assertSame('open', $recent->fresh()->status);
        $entry = $old->history()->latest('id')->first();
        $this->assertSame('expired', $entry->new_status);
        $this->assertNull($entry->changed_by);
        $this->assertStringContainsString('72 hours', $entry->remarks);
        // The requester is told (Alerts::statusChanged).
        $this->assertTrue(Notification::where('user_id', $old->requester_id)->where('title', 'like', '%Expired%')->exists());
    }

    public function test_notified_donors_are_told_the_request_closed(): void
    {
        config(['lifeline.request_expiry_hours' => 72]);
        $request = $this->requestFrom(80);
        $donor = Donor::factory()->create(['verification_status' => 'verified']);
        DonorMatch::create(['blood_request_id' => $request->id, 'donor_id' => $donor->id, 'distance_km' => 1.2]);

        BloodRequest::expireStale();

        $this->assertTrue(Notification::where('user_id', $donor->user_id)->where('title', 'like', '%is closed')->exists());
    }

    public function test_requests_with_an_accepted_donor_or_closed_never_expire(): void
    {
        config(['lifeline.request_expiry_hours' => 72]);
        $donorFound = $this->requestFrom(200, ['status' => 'donor_found']);
        $fulfilled = $this->requestFrom(200, ['status' => 'fulfilled']);

        $this->assertSame(0, BloodRequest::expireStale());
        $this->assertSame('donor_found', $donorFound->fresh()->status);
        $this->assertSame('fulfilled', $fulfilled->fresh()->status);
    }

    public function test_the_clock_restarts_when_the_request_reopens(): void
    {
        config(['lifeline.request_expiry_hours' => 72]);
        $request = $this->requestFrom(100);
        // An accepted donor withdrew 5 hours ago and the request went back to open (DEC-022).
        $this->travelTo(now()->subHours(5));
        RequestHistory::create(['blood_request_id' => $request->id, 'changed_by' => null,
            'old_status' => 'donor_found', 'new_status' => 'open', 'remarks' => 'Donor withdrew']);
        $this->travelBack();

        $this->assertSame(0, BloodRequest::expireStale());
        $this->assertSame('open', $request->fresh()->status);
        $this->assertTrue($request->fresh()->expiresAt()->isFuture());
    }

    public function test_expiry_can_be_turned_off(): void
    {
        config(['lifeline.request_expiry_hours' => 0]);
        $request = $this->requestFrom(500);

        $this->assertSame(0, BloodRequest::expireStale());
        $this->assertSame('open', $request->fresh()->status);
        $this->assertNull($request->fresh()->expiresAt());
    }

    public function test_the_command_expires_requests(): void
    {
        config(['lifeline.request_expiry_hours' => 72]);
        $request = $this->requestFrom(73);

        $this->artisan('lifeline:expire-requests')->expectsOutput('1 request(s) expired.')->assertSuccessful();

        $this->assertSame('expired', $request->fresh()->status);
    }

    // --- Request page: expiry note, share, send again ---

    public function test_an_open_request_shows_when_it_expires_and_can_be_shared_without_the_patient_name(): void
    {
        config(['lifeline.request_expiry_hours' => 72]);
        $request = $this->requestFrom(1, ['blood_type' => 'AB+', 'units' => 2, 'urgency' => 'critical', 'patient_name' => 'Maria Secret']);

        $page = $this->actingAs($request->requester)->get(route('requests.show', $request->id))
            ->assertOk()
            ->assertSee('data-expires-at', false)
            ->assertSee('closes by itself')
            ->assertSee('Share this request')
            ->assertSee('data-url="'.route('track', ['reference' => $request->reference_number]).'"', false)
            ->assertSee('js/share-request.js', false)
            ->assertDontSee('Send this request again');

        // The patient's name is on the page for the requester, but not in the text that gets shared.
        preg_match('/data-text="([^"]*)"/', $page->getContent(), $shared);
        $this->assertStringContainsString('AB+ blood needed, 2 units (Critical)', $shared[1]);
        $this->assertStringNotContainsString('Maria', $shared[1]);
    }

    public function test_a_closed_request_offers_send_again_and_fills_the_form(): void
    {
        $hospital = Hospital::factory()->create(['name' => 'Butuan Medical Center']);
        $request = $this->requestFrom(80, ['status' => 'expired', 'hospital_id' => $hospital->id,
            'blood_type' => 'B-', 'units' => 3, 'urgency' => 'urgent', 'patient_name' => 'Jose Rizal', 'notes' => 'Ward 3']);

        $this->actingAs($request->requester)->get(route('requests.show', $request->id))
            ->assertOk()
            ->assertSee('Send this request again')
            ->assertSee(route('requests.create', ['again' => $request->id]), false)
            ->assertDontSee('Share this request')
            ->assertDontSee('data-expires-at', false);

        $form = $this->actingAs($request->requester)->get(route('requests.create', ['again' => $request->id]))
            ->assertOk()
            ->assertSee('Filled in from your earlier request.')
            ->assertSee('value="Jose Rizal"', false)
            ->assertSee('Ward 3')
            ->assertSee('value="3"', false)
            ->getContent();

        $this->assertMatchesRegularExpression('/value="B-" required\s+checked/', $form);
        $this->assertMatchesRegularExpression('/value="urgent"\s+required\s+checked/', $form);
        $this->assertMatchesRegularExpression('/value="'.$hospital->id.'"[^>]*selected/', $form);
    }

    public function test_send_again_never_fills_from_someone_elses_or_an_open_request(): void
    {
        $theirs = $this->requestFrom(80, ['status' => 'expired', 'patient_name' => 'Not Yours']);
        $open = $this->requestFrom(1, ['patient_name' => 'Still Open']);

        $this->actingAs($open->requester)->get(route('requests.create', ['again' => $theirs->id]))
            ->assertOk()
            ->assertDontSee('Not Yours')
            ->assertDontSee('Filled in from your earlier request.');

        $this->actingAs($open->requester)->get(route('requests.create', ['again' => $open->id]))
            ->assertOk()
            ->assertDontSee('Still Open');
    }

    // --- Directions and Call ---

    public function test_the_request_page_and_donor_alerts_link_to_directions_and_the_hospital_phone(): void
    {
        $hospital = Hospital::factory()->create(['name' => 'Caraga Hospital', 'latitude' => 8.943630,
            'longitude' => 125.518774, 'contact_number' => '(085) 342-1234']);
        $request = $this->requestFrom(1, ['hospital_id' => $hospital->id]);
        $donor = Donor::factory()->create(['verification_status' => 'verified']);
        DonorMatch::create(['blood_request_id' => $request->id, 'donor_id' => $donor->id, 'distance_km' => 1.2]);

        $directions = 'https://www.google.com/maps/dir/?api=1&amp;destination=8.943630,125.518774';

        $this->actingAs($request->requester)->get(route('requests.show', $request->id))
            ->assertSee($directions, false)
            ->assertSee('href="tel:0853421234"', false);

        $this->actingAs($donor->user)->get(route('matches.index'))
            ->assertOk()
            ->assertSee($directions, false)
            ->assertSee('Call (085) 342-1234');
    }

    public function test_the_map_api_gives_the_hospital_phone_for_tap_to_call(): void
    {
        Hospital::factory()->create(['name' => 'With Phone', 'contact_number' => '0853421234']);
        Hospital::factory()->create(['name' => 'No Phone', 'contact_number' => null]);

        $hospitals = collect($this->actingAs(User::factory()->create(['role' => 'requester']))
            ->getJson(route('api.map'))->assertOk()->json('data.hospitals'))->keyBy('name');

        $this->assertSame('0853421234', $hospitals['With Phone']['phone']);
        $this->assertNull($hospitals['No Phone']['phone']);
    }
}
