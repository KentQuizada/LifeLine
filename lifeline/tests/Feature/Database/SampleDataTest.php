<?php

namespace Tests\Feature\Database;

use App\Models\BloodRequest;
use App\Models\Donor;
use App\Models\Hospital;
use App\Models\User;
use Database\Seeders\ButuanHospitals;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SampleDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_sample_data_loads(): void
    {
        $this->seed();

        $this->assertSame(1, User::where('role', 'admin')->count());
        // 5 sample requesters + 1 demo requester; 30 sample donors + 2 demo donors (demo script accounts).
        $this->assertSame(6, User::where('role', 'requester')->count());
        $this->assertSame(32, Donor::count());
        $this->assertSame(count(ButuanHospitals::ALL), Hospital::count());
        $this->assertSame(5, BloodRequest::count());
        $this->assertSame(0, BloodRequest::doesntHave('history')->count());
        $this->assertSame(0, Donor::where('verification_status', 'verified')->whereNull('verified_at')->count());
    }

    /** DEC-031: the real Butuan hospitals and the Red Cross blood center, none of the old samples. */
    public function test_seeded_hospitals_are_the_real_butuan_places(): void
    {
        $this->seed();

        $this->assertSame(0, Hospital::where('name', 'like', 'Sample %')->count());
        $this->assertTrue(Hospital::where('name', 'Butuan Medical Center')->exists());
        $this->assertTrue(Hospital::where('name', 'Manuel J. Santos Hospital')->exists());
        $this->assertSame(1, Hospital::where('type', 'blood_bank')->where('name', 'like', 'Philippine Red Cross%')->count());
        $this->assertSame(0, Hospital::where('city', '!=', 'Butuan City')->count());
        // Inside Butuan City.
        $this->assertSame(0, Hospital::whereNotBetween('latitude', [8.85, 9.05])->orWhereNotBetween('longitude', [125.45, 125.65])->count());
    }

    /** DEC-031: an older database keeps its hospital ids (requests stay linked) but gets the real names. */
    public function test_the_migration_turns_old_sample_hospitals_into_real_ones(): void
    {
        $sample = Hospital::factory()->create(['name' => 'Sample General Hospital']);
        $request = BloodRequest::factory()->create(['hospital_id' => $sample->id]);

        $migration = require database_path('migrations/2026_12_11_120000_replace_sample_hospitals_with_butuan_hospitals.php');
        $migration->up();
        $migration->up(); // running twice changes nothing

        $this->assertSame('Manuel J. Santos Hospital', $request->fresh()->hospital->name);
        $this->assertSame(count(ButuanHospitals::ALL), Hospital::count());
        $this->assertSame(0, Hospital::where('name', 'like', 'Sample %')->count());
    }

    public function test_the_migration_leaves_a_database_without_samples_alone(): void
    {
        Hospital::factory()->create(['name' => 'Admin Added Clinic']);

        (require database_path('migrations/2026_12_11_120000_replace_sample_hospitals_with_butuan_hospitals.php'))->up();

        $this->assertSame(['Admin Added Clinic'], Hospital::pluck('name')->all());
    }

    public function test_reference_number_format(): void
    {
        $reference = BloodRequest::generateReferenceNumber();

        $this->assertMatchesRegularExpression('/^LL-\d{6}-[A-HJ-NP-Z2-9]{6}$/', $reference);
        $this->assertSame(16, strlen($reference));
    }

    public function test_relationships_connect_the_tables(): void
    {
        $this->seed();

        $request = BloodRequest::first();
        $this->assertSame('requester', $request->requester->role);
        $this->assertNotNull($request->hospital);
        $this->assertTrue($request->history->isNotEmpty());

        $donor = Donor::first();
        $this->assertSame($donor->id, $donor->user->donor->id);
    }
}
