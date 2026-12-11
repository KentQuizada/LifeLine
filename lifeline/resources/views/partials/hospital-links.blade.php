{{-- DEC-032: one tap to get there or to call. Google Maps directions work from the phone without an API key. --}}
<span class="d-block small mt-1" data-hospital-links>
    @if ($hospital->latitude !== null && $hospital->longitude !== null)
        <a href="https://www.google.com/maps/dir/?api=1&amp;destination={{ $hospital->latitude }},{{ $hospital->longitude }}"
           target="_blank" rel="noopener" aria-label="Directions to {{ $hospital->name }}">
            <i class="bi bi-sign-turn-right" aria-hidden="true"></i> Directions</a>
    @endif
    @if ($hospital->contact_number)
        @if ($hospital->latitude !== null && $hospital->longitude !== null) · @endif
        <a href="tel:{{ preg_replace('/[^0-9+]/', '', $hospital->contact_number) }}" aria-label="Call {{ $hospital->name }}">
            <i class="bi bi-telephone" aria-hidden="true"></i> Call {{ $hospital->contact_number }}</a>
    @endif
</span>
