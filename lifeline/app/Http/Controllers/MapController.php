<?php

namespace App\Http\Controllers;

use App\Models\Donor;
use Illuminate\View\View;

/** Live map page (DEC-030, Google Maps). The data comes from GET /api/v1/map (Api\LiveMapController). */
class MapController extends Controller
{
    public function __invoke(): View
    {
        return view('map.index', [
            'bloodTypes' => Donor::BLOOD_TYPES,
            'center' => config('lifeline.map.center'),
            'refreshSeconds' => (int) config('lifeline.map.refresh_seconds'),
            'mapsKey' => config('services.google_maps.key'),
            'mapId' => config('services.google_maps.map_id'),
        ]);
    }
}
