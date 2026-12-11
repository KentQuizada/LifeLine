<?php

namespace App\Http\Controllers;

use App\Models\DonorMatch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;

/** "Requests for you": the signed-in donor's matches and their accept / decline answers. */
class DonorMatchController extends Controller
{
    public function index(Request $request): View
    {
        $donor = $request->user()->donor()->firstOrFail();

        return view('matches.index', [
            'matches' => $donor->matches()
                ->with(['bloodRequest.hospital', 'bloodRequest.requester'])
                ->orderByDesc('id')
                ->paginate(15),
        ]);
    }

    public function update(Request $request, int $donorMatch): RedirectResponse
    {
        // Ownership first, so other donors' match ids give 404 whatever the input.
        $match = $request->user()->donor()->firstOrFail()->matches()->findOrFail($donorMatch);

        // Accepting needs the time the donor will go to the hospital (DEC-028); declining does not.
        $data = $request->validate([
            'answer' => ['required', Rule::in(DonorMatch::ANSWERS)],
            'donate_at' => ['exclude_unless:answer,accepted', ...self::scheduleRules()],
        ], self::scheduleMessages());

        try {
            $match->respond($data['answer'], isset($data['donate_at']) ? Carbon::parse($data['donate_at']) : null);
        } catch (InvalidArgumentException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()->route('matches.index')->with('status', $data['answer'] === 'accepted'
            ? 'Thank you! The requester can now see your name, mobile number and when you will donate.'
            : 'You declined this request.');
    }

    /** An accepted donor changes when they will go to the hospital (DEC-028). */
    public function reschedule(Request $request, int $donorMatch): RedirectResponse
    {
        $match = $request->user()->donor()->firstOrFail()->matches()->findOrFail($donorMatch);

        $data = $request->validate(['donate_at' => self::scheduleRules()], self::scheduleMessages());

        try {
            $match->reschedule(Carbon::parse($data['donate_at']));
        } catch (InvalidArgumentException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()->route('matches.index')->with('status', 'Schedule updated. The requester was told.');
    }

    /** An accepted donor cannot make it after all (DEC-022). */
    public function withdraw(Request $request, int $donorMatch): RedirectResponse
    {
        $match = $request->user()->donor()->firstOrFail()->matches()->findOrFail($donorMatch);

        try {
            $match->withdraw();
        } catch (InvalidArgumentException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()->route('matches.index')
            ->with('status', 'You withdrew. The requester was told, so they can look for another donor.');
    }

    /** The datetime-local value is in the app's timezone (Asia/Manila). */
    private static function scheduleRules(): array
    {
        return [
            'required',
            'date',
            'after:now',
            'before_or_equal:'.now()->addDays(DonorMatch::SCHEDULE_MAX_DAYS)->toDateTimeString(),
        ];
    }

    private static function scheduleMessages(): array
    {
        $range = 'Choose a time within the next '.DonorMatch::SCHEDULE_MAX_DAYS.' days.';

        return [
            'donate_at.required' => 'Choose when you can go to the hospital.',
            'donate_at.date' => 'Choose a valid date and time.',
            'donate_at.after' => 'Choose a time later than now.',
            'donate_at.before_or_equal' => $range,
        ];
    }
}
