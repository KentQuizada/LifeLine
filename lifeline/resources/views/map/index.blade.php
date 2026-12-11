@extends('layouts.app')

@section('title', 'Live map')

@php
    // DEC-030: Google Maps when a key is set; otherwise the free OpenStreetMap (Leaflet, no key or card).
    // Leaflet is always loaded so the page can switch to it when Google refuses the key.
    $useGoogle = filled($mapsKey);
@endphp

@push('head')
    <link rel="stylesheet" href="{{ asset('vendor/leaflet/leaflet.css') }}">
@endpush

@section('content')
    <div class="d-flex align-items-center justify-content-between gap-2">
        <h1 class="h4 fw-bold mb-0">Live map</h1>
        <span class="ll-live-dot small fw-semibold" data-live-badge><span aria-hidden="true"></span>Live</span>
    </div>
    <p class="small text-secondary mb-2">
        Tap <strong>Near me</strong> and the map follows you: the nearest hospitals and blood banks update as you move.
        Blood requests show at hospitals, and available donors by blood type. Donor areas are approximate
        (about 1 km); names and homes are never shown.
    </p>

    <div id="live-map-app"
         data-api="{{ route('api.map') }}"
         data-provider="{{ $useGoogle ? 'google' : 'osm' }}"
         data-refresh="{{ $refreshSeconds }}"
         data-map-id="{{ $mapId }}"
         data-center-lat="{{ $center['latitude'] }}" data-center-lng="{{ $center['longitude'] }}">
        <div class="row g-2 align-items-end mb-2">
            <div class="col-7">
                <label for="map_blood_type" class="form-label small mb-1">Blood type</label>
                <select id="map_blood_type" class="form-select form-select-sm">
                    <option value="">All blood types</option>
                    @foreach ($bloodTypes as $type)
                        <option value="{{ $type }}">{{ $type }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-5 d-grid">
                <button type="button" class="btn btn-sm btn-outline-danger" data-use-location aria-pressed="false">
                    <i class="bi bi-crosshair" aria-hidden="true"></i> Near me
                </button>
            </div>
        </div>

        <p class="small mb-2" data-map-status role="status" aria-live="polite">Loading the map…</p>

        <div class="ll-map rounded-4 border mb-2" data-map aria-label="Map of blood requests, hospitals and approximate donor areas"></div>
        <div class="ll-map-legend small text-secondary mb-3">
            <span><span class="ll-legend-swatch ll-legend-request" aria-hidden="true"></span>Hospital with blood requests</span>
            <span><span class="ll-legend-swatch ll-legend-hospital" aria-hidden="true"></span>Hospital / blood bank</span>
            <span><span class="ll-legend-swatch ll-legend-donor" aria-hidden="true"></span>Donors (blood type × count)</span>
            <span><span class="ll-legend-swatch ll-legend-me" aria-hidden="true"></span>You (live)</span>
        </div>

        <div class="d-flex flex-wrap gap-1 mb-3" data-type-summary aria-label="Available donors by blood type"></div>

        <h2 class="ll-section-label">Hospitals near you now</h2>
        <ul class="list-group shadow-sm mb-3" data-nearest-list></ul>

        <h2 class="ll-section-label">Blood requests now</h2>
        <ul class="list-group shadow-sm mb-3" data-request-list></ul>

        <h2 class="ll-section-label">Donors nearby</h2>
        <ul class="list-group shadow-sm mb-3" data-donor-list></ul>

        <h2 class="ll-section-label">Hospitals and blood banks</h2>
        <ul class="list-group shadow-sm mb-3" data-hospital-list></ul>
    </div>

    <p class="small text-secondary">
        <i class="bi bi-info-circle" aria-hidden="true"></i>
        These are potential donors only. Contact details are shared after a donor accepts a request, and final
        compatibility and eligibility are confirmed by healthcare professionals.
    </p>
@endsection

@push('scripts')
    <script src="{{ asset('vendor/leaflet/leaflet.js') }}"></script>
    <script src="{{ asset('js/map.js') }}"></script>
    @if ($useGoogle)
        <script async
                src="https://maps.googleapis.com/maps/api/js?{{ http_build_query(['key' => $mapsKey, 'v' => 'weekly', 'loading' => 'async', 'libraries' => 'marker', 'callback' => 'llInitMap']) }}"></script>
    @endif
@endpush
