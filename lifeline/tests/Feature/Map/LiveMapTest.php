<?php

namespace Tests\Feature\Map;

use App\Models\BloodRequest;
use App\Models\Donor;
use App\Models\Hospital;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** DEC-030: the Google live map shows requests and donor areas by blood type, never identities (DEC-004). */
class LiveMapTest extends TestCase
{
    use RefreshDatabase;

    private User $requester;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requester = User::factory()->create(['role' => 'requester']);
    }

    private function donor(array $attributes = []): Donor
    {
        return Donor::factory()->create($attributes + [
            'blood_type' => 'O+',
            'approx_latitude' => 8.95,
            'approx_longitude' => 125.55,
            'verification_status' => 'verified',
            'is_available' => true,
            'location_sharing' => true,
        ]);
    }

    // --- Page ---

    public function test_the_map_page_loads_google_maps_with_the_key(): void
    {
        config(['services.google_maps.key' => 'test-browser-key', 'services.google_maps.map_id' => 'abc123']);

        $this->actingAs($this->requester)->get(route('map'))
            ->assertOk()
            ->assertSee('Live map')
            ->assertSee(route('api.map'), false)
            ->assertSee('data-refresh="30"', false)
            ->assertSee('data-map-id="abc123"', false)
            ->assertSee('maps.googleapis.com/maps/api/js?key=test-browser-key', false)
            ->assertSee('callback=llInitMap', false)
            ->assertSee('js/map.js', false);

        $this->actingAs($this->donor()->user)->get(route('map'))->assertOk();
    }

    public function test_with_a_key_the_page_uses_google_and_keeps_openstreetmap_as_fallback(): void
    {
        config(['services.google_maps.key' => 'test-browser-key']);

        $this->actingAs($this->requester)->get(route('map'))
            ->assertSee('data-provider="google"', false)
            ->assertSee('vendor/leaflet/leaflet.js', false);
    }

    public function test_without_a_key_the_page_uses_the_free_openstreetmap(): void
    {
        config(['services.google_maps.key' => null]);

        $this->actingAs($this->requester)->get(route('map'))
            ->assertOk()
            ->assertSee('data-provider="osm"', false)
            ->assertSee('vendor/leaflet/leaflet.js', false)
            ->assertSee('vendor/leaflet/leaflet.css', false)
            ->assertDontSee('maps.googleapis.com', false)
            ->assertSee('data-map', false)
            ->assertSee('data-request-list', false);
    }

    /** DEC-031: "Near me" follows the device and lists the hospitals nearest to where the user is now. */
    public function test_the_map_page_has_near_me_and_the_nearest_hospitals_list(): void
    {
        $this->actingAs($this->requester)->get(route('map'))
            ->assertOk()
            ->assertSee('data-use-location aria-pressed="false"', false)
            ->assertSee('Hospitals near you now')
            ->assertSee('data-nearest-list', false)
            ->assertSee('You (live)');
    }

    public function test_the_map_tab_is_in_the_bottom_navigation(): void
    {
        $this->actingAs($this->requester)->get(route('home'))
            ->assertSee('href="'.route('map').'"', false);
    }

    // --- Access ---

    public function test_guests_and_admins_cannot_use_the_map(): void
    {
        $this->get(route('map'))->assertRedirect(route('login'));
        $this->getJson(route('api.map'))->assertUnauthorized();

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->getJson(route('api.map'))->assertForbidden();
    }

    public function test_the_map_api_uses_the_login_session(): void
    {
        $this->assertContains('web', Route::getRoutes()->getByName('api.map')->gatherMiddleware());
    }

    // --- Donors ---

    public function test_only_searchable_donors_with_a_shared_location_are_shown(): void
    {
        $this->donor();
        $this->donor(['is_available' => false, 'approx_longitude' => 125.60]);
        $this->donor(['verification_status' => 'pending', 'approx_longitude' => 125.61]);
        $this->donor(['location_sharing' => false, 'approx_longitude' => 125.62]);
        $this->donor(['approx_latitude' => null, 'approx_longitude' => null]);

        $this->actingAs($this->requester)->getJson(route('api.map'))
            ->assertOk()
            ->assertJsonPath('data.donor_count', 1)
            ->assertJsonCount(1, 'data.donor_areas');
    }

    public function test_donors_in_the_same_square_are_one_area_counted_by_blood_type(): void
    {
        $this->donor();
        $this->donor();
        $this->donor(['blood_type' => 'A-']);
        $this->donor(['blood_type' => 'B+', 'approx_longitude' => 125.60]);

        $response = $this->actingAs($this->requester)->getJson(route('api.map', [
            'latitude' => 8.95, 'longitude' => 125.54,
        ]))->assertOk();

        $response->assertJsonPath('data.donor_count', 4)
            ->assertJsonCount(2, 'data.donor_areas')
            ->assertJsonPath('data.donor_areas.0.count', 3)
            ->assertJsonPath('data.donor_areas.0.blood_types', ['A-' => 1, 'O+' => 2])
            ->assertJsonPath('data.donor_areas.0.distance_km', 1)
            ->assertJsonPath('data.donor_areas.1.blood_types', ['B+' => 1]);
    }

    public function test_donors_never_see_themselves(): void
    {
        $self = $this->donor();

        $this->actingAs($self->user)->getJson(route('api.map'))->assertJsonPath('data.donor_count', 0);
    }

    public function test_responses_hold_only_approximate_areas_and_no_identity(): void
    {
        $donor = $this->donor();
        $donor->user->update(['first_name' => 'Secretname', 'mobile_number' => '09171234567']);

        $response = $this->actingAs($this->requester)->getJson(route('api.map'))->assertOk();

        $area = $response->json('data.donor_areas.0');
        $this->assertSame(['latitude', 'longitude', 'distance_km', 'count', 'blood_types'], array_keys($area));
        $this->assertSame(round($area['latitude'], 2), $area['latitude']);
        $this->assertSame(round($area['longitude'], 2), $area['longitude']);
        $response->assertDontSee('Secretname')->assertDontSee('09171234567')->assertDontSee($donor->user->email);
    }

    // --- Requests at hospitals ---

    public function test_hospitals_list_their_requests_that_still_look_for_donors(): void
    {
        $hospital = Hospital::factory()->create(['name' => 'Sample Map Hospital', 'latitude' => 8.95, 'longitude' => 125.54]);
        BloodRequest::factory()->create(['hospital_id' => $hospital->id, 'blood_type' => 'O-', 'units' => 2, 'urgency' => 'critical', 'patient_name' => 'Hiddenpatient']);
        BloodRequest::factory()->create(['hospital_id' => $hospital->id, 'blood_type' => 'A+', 'urgency' => 'urgent', 'status' => 'donor_found']);
        BloodRequest::factory()->create(['hospital_id' => $hospital->id, 'status' => 'fulfilled']);
        BloodRequest::factory()->create(['hospital_id' => $hospital->id, 'status' => 'cancelled']);

        $response = $this->actingAs($this->requester)->getJson(route('api.map'))->assertOk();

        $response->assertJsonPath('data.request_count', 2)
            ->assertJsonPath('data.hospitals.0.name', 'Sample Map Hospital')
            ->assertJsonCount(2, 'data.hospitals.0.requests')
            ->assertJsonPath('data.hospitals.0.requests.0.blood_type', 'O-')
            ->assertJsonPath('data.hospitals.0.requests.0.units', 2)
            ->assertJsonPath('data.hospitals.0.requests.0.urgency', 'critical')
            ->assertJsonPath('data.hospitals.0.requests.1.status', 'Donor found')
            ->assertDontSee('Hiddenpatient')
            ->assertDontSee('LL-');

        $this->assertSame(['blood_type', 'units', 'urgency', 'status', 'minutes_ago'],
            array_keys($response->json('data.hospitals.0.requests.0')));
    }

    public function test_the_blood_type_filter_applies_to_donors_and_requests(): void
    {
        $hospital = Hospital::factory()->create();
        BloodRequest::factory()->create(['hospital_id' => $hospital->id, 'blood_type' => 'O+']);
        BloodRequest::factory()->create(['hospital_id' => $hospital->id, 'blood_type' => 'B-']);
        $this->donor();
        $this->donor(['blood_type' => 'B-', 'approx_longitude' => 125.60]);

        $this->actingAs($this->requester)->getJson(route('api.map', ['blood_type' => 'B-']))
            ->assertOk()
            ->assertJsonPath('data.request_count', 1)
            ->assertJsonPath('data.hospitals.0.requests.0.blood_type', 'B-')
            ->assertJsonPath('data.donor_count', 1)
            ->assertJsonPath('data.donor_areas.0.blood_types', ['B-' => 1]);
    }

    // --- Centre ---

    public function test_the_centre_is_butuan_then_the_donors_own_area_then_the_chosen_point(): void
    {
        $this->actingAs($this->requester)->getJson(route('api.map'))
            ->assertJsonPath('data.center.source', 'default')
            ->assertJsonPath('data.center.latitude', 8.95);

        $donor = $this->donor(['approx_latitude' => 8.93, 'approx_longitude' => 125.51]);
        $this->actingAs($donor->user)->getJson(route('api.map'))
            ->assertJsonPath('data.center.source', 'profile')
            ->assertJsonPath('data.center.latitude', 8.93);

        $this->actingAs($donor->user)->getJson(route('api.map', ['latitude' => 9.0123, 'longitude' => 125.6789]))
            ->assertJsonPath('data.center.source', 'user')
            ->assertJsonPath('data.center.latitude', 9.01)
            ->assertJsonPath('data.center.longitude', 125.68);
    }

    public function test_invalid_filters_are_rejected_as_json(): void
    {
        $this->actingAs($this->requester)->getJson(route('api.map', ['blood_type' => 'Z+']))
            ->assertUnprocessable()->assertJsonValidationErrors('blood_type');
        $this->actingAs($this->requester)->getJson(route('api.map', ['latitude' => 8.95]))
            ->assertUnprocessable()->assertJsonValidationErrors('longitude');
    }
}
