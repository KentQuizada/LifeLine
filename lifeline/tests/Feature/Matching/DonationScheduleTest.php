<?php

namespace Tests\Feature\Matching;

use App\Models\BloodRequest;
use App\Models\Donor;
use App\Models\DonorMatch;
use App\Models\Hospital;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** DEC-028: a donor who accepts says when they will donate, and the requester is told that time. */
class DonationScheduleTest extends TestCase
{
    use RefreshDatabase;

    private Donor $donor;

    private User $requester;

    private BloodRequest $bloodRequest;

    private DonorMatch $match;

    protected function setUp(): void
    {
        parent::setUp();

        // A fixed "now" so the times in the messages are predictable (Asia/Manila, config/app.php).
        Carbon::setTestNow(Carbon::parse('2026-12-11 08:00'));

        $this->donor = Donor::factory()->create(['blood_type' => 'O-', 'verification_status' => 'verified', 'is_available' => true]);
        $this->donor->user->update(['first_name' => 'Ana', 'last_name' => 'Reyes']);
        $this->requester = User::factory()->create(['role' => 'requester']);
        $this->bloodRequest = BloodRequest::submit($this->requester, [
            'hospital_id' => Hospital::factory()->create(['name' => 'Schedule Test Hospital'])->id,
            'patient_name' => 'Patient',
            'blood_type' => 'A+',
            'units' => 1,
            'urgency' => 'urgent',
            'notes' => null,
        ]);
        $this->match = $this->bloodRequest->matches()->create(['donor_id' => $this->donor->id, 'distance_km' => 3]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function accept(?string $donateAt)
    {
        return $this->actingAs($this->donor->user)
            ->from(route('matches.index'))
            ->patch(route('matches.update', $this->match->id), ['answer' => 'accepted', 'donate_at' => $donateAt]);
    }

    private function latestAlertFor(User $user): Notification
    {
        return Notification::where('user_id', $user->id)->latest('id')->firstOrFail();
    }

    public function test_accepting_saves_the_time_and_tells_the_requester_when(): void
    {
        $this->accept('2026-12-12T09:00')->assertRedirect(route('matches.index'))->assertSessionHas('status');

        $this->match->refresh();
        $this->assertSame('accepted', $this->match->status);
        $this->assertSame('2026-12-12 09:00', $this->match->donate_at->format('Y-m-d H:i'));

        $alert = $this->latestAlertFor($this->requester);
        $this->assertSame('Donor match found!', $alert->title);
        $this->assertStringContainsString('Ana Reyes', $alert->message);
        $this->assertStringContainsString('Schedule Test Hospital on Sat, Dec 12, 9:00 AM', $alert->message);
    }

    public function test_accepting_without_a_time_is_refused(): void
    {
        $this->accept(null)->assertSessionHasErrors(['donate_at' => 'Choose when you can go to the hospital.']);

        $this->assertSame('notified', $this->match->fresh()->status);
        $this->assertSame(0, Notification::where('user_id', $this->requester->id)->where('title', 'Donor match found!')->count());
    }

    public function test_a_time_in_the_past_or_too_far_ahead_is_refused(): void
    {
        $this->accept('2026-12-11T07:00')->assertSessionHasErrors(['donate_at' => 'Choose a time later than now.']);
        $this->accept('2026-12-30T09:00')->assertSessionHasErrors(['donate_at' => 'Choose a time within the next 14 days.']);

        $this->assertSame('notified', $this->match->fresh()->status);
    }

    public function test_declining_needs_no_time(): void
    {
        $this->actingAs($this->donor->user)
            ->patch(route('matches.update', $this->match->id), ['answer' => 'declined'])
            ->assertSessionHasNoErrors();

        $this->assertSame('declined', $this->match->fresh()->status);
        $this->assertNull($this->match->fresh()->donate_at);
    }

    public function test_the_model_also_refuses_an_acceptance_without_a_time(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->match->respond('accepted');
    }

    public function test_the_donor_can_change_the_time_and_the_requester_is_told(): void
    {
        $this->accept('2026-12-12T09:00');

        $this->actingAs($this->donor->user)
            ->patch(route('matches.schedule', $this->match->id), ['donate_at' => '2026-12-13T14:30'])
            ->assertRedirect(route('matches.index'))
            ->assertSessionHas('status');

        $this->assertSame('2026-12-13 14:30', $this->match->fresh()->donate_at->format('Y-m-d H:i'));

        $alert = $this->latestAlertFor($this->requester);
        $this->assertSame('Donation time changed', $alert->title);
        $this->assertStringContainsString('Sun, Dec 13, 2:30 PM', $alert->message);
    }

    public function test_only_an_accepted_match_can_be_rescheduled(): void
    {
        $this->actingAs($this->donor->user)
            ->from(route('matches.index'))
            ->patch(route('matches.schedule', $this->match->id), ['donate_at' => '2026-12-13T14:30'])
            ->assertSessionHas('error', 'Only an accepted request can be rescheduled.');

        $this->assertNull($this->match->fresh()->donate_at);
    }

    public function test_a_closed_request_cannot_be_rescheduled(): void
    {
        $this->accept('2026-12-12T09:00');
        $this->bloodRequest->refresh()->changeStatus('cancelled', $this->requester, 'Not needed');

        $this->actingAs($this->donor->user)
            ->from(route('matches.index'))
            ->patch(route('matches.schedule', $this->match->id), ['donate_at' => '2026-12-13T14:30'])
            ->assertSessionHas('error', 'This request is already closed.');

        $this->assertSame('2026-12-12 09:00', $this->match->fresh()->donate_at->format('Y-m-d H:i'));
    }

    public function test_another_donor_cannot_reschedule_this_match(): void
    {
        $this->accept('2026-12-12T09:00');
        $other = Donor::factory()->create();

        $this->actingAs($other->user)
            ->patch(route('matches.schedule', $this->match->id), ['donate_at' => '2026-12-13T14:30'])
            ->assertNotFound();
    }

    public function test_the_donor_and_the_requester_both_see_the_time(): void
    {
        $this->accept('2026-12-12T09:00');

        $this->actingAs($this->donor->user)->get(route('matches.index'))
            ->assertSee('You will donate')
            ->assertSee('Sat, Dec 12, 9:00 AM')
            ->assertSee('Change time');

        $this->actingAs($this->requester)->getJson(route('api.requests.matches', $this->bloodRequest->id))
            ->assertOk()
            ->assertJsonPath('data.0.donor.donate_at', 'Sat, Dec 12, 9:00 AM');

        $this->actingAs($this->requester)->get(route('requests.donor', [$this->bloodRequest->id, $this->match->id]))
            ->assertSee('Will donate on Sat, Dec 12, 9:00 AM');
    }

    public function test_a_waiting_donor_sees_the_time_picker(): void
    {
        $this->actingAs($this->donor->user)->get(route('matches.index'))
            ->assertSee('When can you go to Schedule Test Hospital?')
            ->assertSee('name="donate_at"', false);
    }
}
