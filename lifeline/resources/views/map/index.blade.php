@extends('layouts.app')

@section('title', 'Live map')

@php
    // Without a key Google still draws the map on localhost, marked "For development purposes only".
    // Online a key is required, so without one the page shows the live lists only (DEC-030).
    $loadGoogle = filled($mapsKey) || app()->environment('local');
@endphp

@section('content')
    <div class="d-flex align-items-center justify-content-between gap-2">
        <h1 class="h4 fw-bold mb-0">Live map</h1>
        <span class="ll-live-dot small fw-semibold" data-live-badge><span aria-hidden="true"></span>Live</span>
    </div>
    <p class="small text-secondary mb-2">
        Blood requests at hospitals and available donors near you, by blood type. Donor areas are approximate
        (about 1 km); names and homes are never shown.
    </p>

    <div id="live-map-app"
         data-api="{{ route('api.map') }}"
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
                <button type="button" class="btn btn-sm btn-outline-danger" data-use-location>
                    <i class="bi bi-crosshair" aria-hidden="true"></i> Near me
                </button>
            </div>
        </div>

        <p class="small mb-2" data-map-status role="status" aria-live="polite">Loading the map…</p>

        @if ($loadGoogle)
            <div class="ll-map rounded-4 border mb-2" data-map aria-label="Map of blood requests, hospitals and approximate donor areas"></div>
            <div class="ll-map-legend small text-secondary mb-3">
                <span><span class="ll-legend-swatch ll-legend-request" aria-hidden="true"></span>Hospital with blood requests</span>
                <span><span class="ll-legend-swatch ll-legend-hospital" aria-hidden="true"></span>Hospital / blood bank</span>
                <span><span class="ll-legend-swatch ll-legend-donor" aria-hidden="true"></span>Donors (blood type × count)</span>
            </div>
        @else
            <div class="alert alert-secondary small">The map picture is off until a Google Maps key is set; the lists below still update live.</div>
        @endif

        <div class="d-flex flex-wrap gap-1 mb-3" data-type-summary aria-label="Available donors by blood type"></div>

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
    <script src="{{ asset('js/map.js') }}"></script>
    @if ($loadGoogle)
        <script async
                src="https://maps.googleapis.com/maps/api/js?{{ http_build_query(array_filter(['key' => $mapsKey, 'v' => 'weekly', 'loading' => 'async', 'libraries' => 'marker', 'callback' => 'llInitMap'])) }}"></script>
    @endif
@endpush
