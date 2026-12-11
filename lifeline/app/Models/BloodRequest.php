<?php

namespace App\Models;

use App\Support\Alerts;
use App\Support\Distance;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class BloodRequest extends Model
{
    use HasFactory;

    public const STATUSES = ['open', 'donor_found', 'fulfilled', 'cancelled', 'expired'];

    public const STATUS_LABELS = [
        'open' => 'Looking for donors',
        'donor_found' => 'Donor found',
        'fulfilled' => 'Fulfilled',
        'cancelled' => 'Cancelled',
        'expired' => 'Expired',
    ];

    /**
     * Allowed status changes. fulfilled, cancelled and expired are final.
     * donor_found is set by matching (M2.3); expired by the admin override (M2.6).
     */
    public const TRANSITIONS = [
        'open' => ['donor_found', 'fulfilled', 'cancelled', 'expired'],
        // Never back to open here; only reopen() does that, when the last accepted donor withdraws (DEC-022).
        'donor_found' => ['fulfilled', 'cancelled', 'expired'],
        'fulfilled' => [],
        'cancelled' => [],
        'expired' => [],
    ];

    /** Statuses in which a request still looks for donors: matching runs and donors may answer. */
    public const LOOKING_FOR_DONORS = ['open', 'donor_found'];

    /**
     * Red-cell (whole blood) ABO/Rh compatibility: recipient type => donor types it may receive.
     * LifeLine only suggests potential donors; professionals confirm compatibility (DEC-007).
     */
    public const COMPATIBLE_DONORS = [
        'O-' => ['O-'],
        'O+' => ['O+', 'O-'],
        'A-' => ['A-', 'O-'],
        'A+' => ['A+', 'A-', 'O+', 'O-'],
        'B-' => ['B-', 'O-'],
        'B+' => ['B+', 'B-', 'O+', 'O-'],
        'AB-' => ['AB-', 'A-', 'B-', 'O-'],
        'AB+' => ['AB+', 'AB-', 'A+', 'A-', 'B+', 'B-', 'O+', 'O-'],
    ];

    private const REFERENCE_ATTEMPTS = 5;

    // reference_number, requester_id and status are set only by submit() and changeStatus().
    protected $fillable = [
        'hospital_id',
        'patient_name',
        'blood_type',
        'units',
        'urgency',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'units' => 'integer',
        ];
    }

    /** Format LL-YYMMDD-XXXXXX. Uniqueness is enforced by the database (DEC-006). */
    public static function generateReferenceNumber(): string
    {
        $characters = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $suffix = '';

        for ($i = 0; $i < 6; $i++) {
            $suffix .= $characters[random_int(0, strlen($characters) - 1)];
        }

        return 'LL-'.now()->format('ymd').'-'.$suffix;
    }

    /**
     * The only way to create a request: unique reference number (DEC-006), status open,
     * and the first request_history row, saved together.
     */
    public static function submit(User $requester, array $details, ?callable $generateReference = null): self
    {
        $generateReference ??= fn (): string => self::generateReferenceNumber();

        for ($attempt = 1; $attempt <= self::REFERENCE_ATTEMPTS; $attempt++) {
            $reference = $generateReference();

            // Check first (DEC-006); the UNIQUE index still catches a request saved in between.
            if (self::where('reference_number', $reference)->exists()) {
                continue;
            }

            try {
                return DB::transaction(function () use ($requester, $details, $reference) {
                    $bloodRequest = new self($details);
                    $bloodRequest->reference_number = $reference;
                    $bloodRequest->requester_id = $requester->id;
                    $bloodRequest->status = 'open';
                    $bloodRequest->save();

                    $bloodRequest->history()->create([
                        'changed_by' => $requester->id,
                        'old_status' => null,
                        'new_status' => 'open',
                        'remarks' => 'Request submitted',
                    ]);

                    return $bloodRequest;
                });
            } catch (UniqueConstraintViolationException) {
                // Another request took this reference after the check. Try a new one.
            }
        }

        throw new RuntimeException('Could not generate a unique reference number. Please try again.');
    }

    public function canChangeTo(string $status): bool
    {
        return in_array($status, self::TRANSITIONS[$this->status] ?? [], true);
    }

    /**
     * The only way to change a status: checks TRANSITIONS and writes request_history
     * in the same transaction. Nothing on this model changes unless the change is allowed.
     */
    public function changeStatus(string $status, ?User $changedBy, ?string $remarks = null): void
    {
        $this->applyStatus($status, $changedBy, $remarks,
            fn (string $oldStatus) => in_array($status, self::TRANSITIONS[$oldStatus] ?? [], true));
    }

    /**
     * DEC-032: closes every request that has been "Looking for donors" (open, no accepted donor) for longer
     * than lifeline.request_expiry_hours since its last status change. Goes through changeStatus(), so the
     * history is written and the requester and notified donors are told. Returns how many were closed.
     */
    public static function expireStale(): int
    {
        $hours = (int) config('lifeline.request_expiry_hours');
        if ($hours <= 0) {
            return 0;
        }

        $cutoff = now()->subHours($hours);
        $expired = 0;

        self::where('status', 'open')
            ->where('created_at', '<=', $cutoff)
            ->whereDoesntHave('history', fn ($query) => $query->where('created_at', '>', $cutoff))
            ->orderBy('id')
            ->each(function (self $request) use ($hours, &$expired) {
                try {
                    $request->changeStatus('expired', null,
                        "No donor accepted within {$hours} hours. Send the request again if blood is still needed.");
                    $expired++;
                } catch (InvalidArgumentException) {
                    // A donor accepted or the requester closed it at the same moment: nothing to do.
                }
            });

        return $expired;
    }

    /** DEC-032: when this request closes by itself if no donor accepts, or null when it will not. */
    public function expiresAt(): ?\Illuminate\Support\Carbon
    {
        $hours = (int) config('lifeline.request_expiry_hours');
        if ($hours <= 0 || $this->status !== 'open') {
            return null;
        }

        $lastChange = $this->relationLoaded('history')
            ? $this->history->max('created_at')
            : $this->history()->max('created_at');

        return \Illuminate\Support\Carbon::parse($lastChange ?? $this->created_at)->addHours($hours);
    }

    /**
     * donor_found back to open, only when the last accepted donor withdrew (DonorMatch::withdraw(), DEC-022).
     * Kept out of TRANSITIONS so requesters and admins can never reopen a request themselves.
     */
    public function reopen(User $changedBy, string $remarks): void
    {
        $this->applyStatus('open', $changedBy, $remarks,
            fn (string $oldStatus) => $oldStatus === 'donor_found'
                && ! $this->matches()->where('status', 'accepted')->exists());
    }

    private function applyStatus(string $status, ?User $changedBy, ?string $remarks, callable $allowed): void
    {
        DB::transaction(function () use ($status, $changedBy, $remarks, $allowed) {
            // Read the saved status under a row lock, so two changes at the same moment cannot both pass.
            $oldStatus = self::whereKey($this->id)->lockForUpdate()->value('status');

            if (! $allowed($oldStatus)) {
                throw new InvalidArgumentException("A {$oldStatus} request cannot become {$status}.");
            }

            $this->status = $status;
            $this->save();

            $this->history()->create([
                'changed_by' => $changedBy?->id,
                'old_status' => $oldStatus,
                'new_status' => $status,
                'remarks' => $remarks,
            ]);

            // M2.5: notify once the change is saved (runs right away when there is no transaction).
            DB::afterCommit(fn () => Alerts::statusChanged($this, $status, $changedBy));
        });
    }

    /**
     * Rule-based matching (DEC-016): adds a "notified" match for each of the nearest eligible donors
     * this request has not matched yet, ranked by distance from the hospital (DEC-014). Donors without a
     * shared location are still candidates, with an unknown distance, after all located donors (DEC-026).
     * Returns how many matches were added. Closed requests are never matched.
     */
    public function matchDonors(): int
    {
        return DB::transaction(function (): int {
            // Re-read the status under the same row lock changeStatus() and respond() use, so a request
            // cancelled at the same moment never gets new "notified" donors.
            $status = self::whereKey($this->id)->lockForUpdate()->value('status');

            return in_array($status, self::LOOKING_FOR_DONORS, true) ? $this->addNearestDonors() : 0;
        });
    }

    private function addNearestDonors(): int
    {
        $hospital = $this->hospital;

        // Only the columns ranking needs (DEC-004).
        $nearest = Donor::eligibleFor($this)
            ->orderBy('id')
            ->get(['id', 'location_sharing', 'approx_latitude', 'approx_longitude'])
            ->map(fn (Donor $donor) => [
                'donor_id' => $donor->id,
                'distance_km' => $donor->hasSharedLocation() ? round(Distance::km(
                    (float) $hospital->latitude,
                    (float) $hospital->longitude,
                    (float) $donor->approx_latitude,
                    (float) $donor->approx_longitude,
                ), 2) : null,
            ])
            // Known distances first, nearest first; unknown distances last (stable sort keeps id order).
            ->sortBy(fn (array $candidate) => [$candidate['distance_km'] === null ? 1 : 0, $candidate['distance_km'] ?? 0])
            ->take(config('lifeline.match_limit'));

        $added = 0;

        foreach ($nearest as $candidate) {
            // The UNIQUE (request, donor) index is the final guard if two runs overlap.
            $match = $this->matches()->firstOrCreate(
                ['donor_id' => $candidate['donor_id']],
                ['distance_km' => $candidate['distance_km']]
            );
            if ($match->wasRecentlyCreated) {
                $added++;
                // M2.5: tell the donor about the request (in-app, plus email if they keep it on).
                DB::afterCommit(fn () => Alerts::newMatch($match));
            }
        }

        return $added;
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function hospital(): BelongsTo
    {
        return $this->belongsTo(Hospital::class);
    }

    public function history(): HasMany
    {
        return $this->hasMany(RequestHistory::class);
    }

    public function matches(): HasMany
    {
        return $this->hasMany(DonorMatch::class);
    }
}
