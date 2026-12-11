<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BloodRequest;
use App\Models\Donor;
use App\Models\Hospital;
use App\Support\Distance;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Live map data (DEC-030), polled by public/js/map.js. Only signed-in donors and requesters (DEC-015).
 *
 * Donors come grouped by their approximate square (2 decimals, about 1 km) with a count per blood type:
 * no ids, names, contact details or single-donor rows (DEC-004). Hospitals are public places and keep
 * exact coordinates; each lists the blood requests there that still look for donors, with blood type,
 * units and urgency only (the same fields public tracking shows, never the patient or the requester).
 */
class LiveMapController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'blood_type' => ['nullable', Rule::in(Donor::BLOOD_TYPES)],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
        ]);
        $bloodType = $data['blood_type'] ?? null;
        $center = $this->center($request, $data);

        $distance = fn ($latitude, $longitude): int => max(1, (int) round(Distance::km(
            (float) $center['latitude'], (float) $center['longitude'], (float) $latitude, (float) $longitude
        )));

        // Starts from searchable() like matching; the map also needs a shared location.
        $donors = Donor::searchable()
            ->where('location_sharing', true)
            ->whereNotNull('approx_latitude')
            ->whereNotNull('approx_longitude')
            ->where('user_id', '!=', $request->user()->id)
            ->when($bloodType, fn ($query, $type) => $query->where('blood_type', $type))
            ->get(['blood_type', 'approx_latitude', 'approx_longitude'])
            ->map(fn (Donor $donor) => [
                'blood_type' => $donor->blood_type,
                'latitude' => round((float) $donor->approx_latitude, 2),
                'longitude' => round((float) $donor->approx_longitude, 2),
                'distance_km' => $distance($donor->approx_latitude, $donor->approx_longitude),
            ])
            ->sortBy('distance_km')
            ->take(config('lifeline.map.donor_limit'));

        // One entry per approximate square, so the map never shows a single donor's own point.
        $donorAreas = $donors
            ->groupBy(fn (array $donor) => $donor['latitude'].','.$donor['longitude'])
            ->map(function ($group) {
                $types = $group->countBy('blood_type')->sortKeys()->all();

                return [
                    'latitude' => $group[0]['latitude'],
                    'longitude' => $group[0]['longitude'],
                    'distance_km' => $group[0]['distance_km'],
                    'count' => $group->count(),
                    'blood_types' => $types,
                ];
            })
            ->sortBy('distance_km')
            ->values();

        $requests = BloodRequest::whereIn('status', BloodRequest::LOOKING_FOR_DONORS)
            ->when($bloodType, fn ($query, $type) => $query->where('blood_type', $type))
            ->orderByRaw("urgency = 'critical' desc")
            ->latest()
            ->get(['hospital_id', 'blood_type', 'units', 'urgency', 'status', 'created_at'])
            ->groupBy('hospital_id');

        $hospitals = Hospital::get(['id', 'name', 'type', 'latitude', 'longitude', 'contact_number'])
            ->map(fn (Hospital $hospital) => [
                'name' => $hospital->name,
                'type' => $hospital->type,
                'phone' => $hospital->contact_number ?: null, // public hospital line, for tap-to-call (DEC-032)
                'latitude' => (float) $hospital->latitude,
                'longitude' => (float) $hospital->longitude,
                'distance_km' => $distance($hospital->latitude, $hospital->longitude),
                'requests' => $requests->get($hospital->id, collect())->map(fn (BloodRequest $bloodRequest) => [
                    'blood_type' => $bloodRequest->blood_type,
                    'units' => $bloodRequest->units,
                    'urgency' => $bloodRequest->urgency,
                    'status' => BloodRequest::STATUS_LABELS[$bloodRequest->status],
                    'minutes_ago' => (int) $bloodRequest->created_at->diffInMinutes(now(), true),
                ])->values()->all(),
            ])
            ->sortBy([['distance_km', 'asc'], ['name', 'asc']])
            ->values();

        return response()->json(['data' => [
            'center' => $center,
            'donor_areas' => $donorAreas->all(),
            'donor_count' => $donors->count(),
            'hospitals' => $hospitals->all(),
            'request_count' => $requests->flatten(1)->count(),
            'updated_at' => now()->toIso8601String(),
        ]]);
    }

    /**
     * The point distances are measured from: the one the user chose (rounded to about 1 km), else a
     * donor's own saved approximate location, else Butuan City.
     */
    private function center(Request $request, array $data): array
    {
        if (isset($data['latitude'])) {
            return [
                'latitude' => round((float) $data['latitude'], 2),
                'longitude' => round((float) $data['longitude'], 2),
                'source' => 'user',
            ];
        }

        $donor = $request->user()->donor;
        if ($donor?->hasSharedLocation()) {
            return [
                'latitude' => round((float) $donor->approx_latitude, 2),
                'longitude' => round((float) $donor->approx_longitude, 2),
                'source' => 'profile',
            ];
        }

        return config('lifeline.map.center') + ['source' => 'default'];
    }
}
