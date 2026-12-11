@extends('layouts.app')

@section('title', 'Emergency request')

@section('content')
    <h1 class="h4 fw-bold"><i class="bi bi-plus-circle-fill text-brand" aria-hidden="true"></i> Emergency blood request</h1>
    <p class="text-secondary">Tell us what the hospital needs. You will get a reference number to track the request.</p>
    @if ($again)
        <div class="alert alert-info small" role="status">
            <i class="bi bi-arrow-repeat" aria-hidden="true"></i> Filled in from your earlier request. Check the details, then send.
        </div>
    @endif

    <form method="POST" action="{{ route('requests.store') }}" class="card card-body shadow-sm mb-3" data-submit-once>
        @csrf

        <fieldset class="mb-3">
            <legend class="form-label fs-6">Blood type needed</legend>
            <div class="row g-2">
                @foreach ($bloodTypes as $type)
                    <div class="col-3">
                        <input type="radio" class="btn-check" name="blood_type" id="blood_type_{{ $loop->index }}"
                               value="{{ $type }}" required @checked(old('blood_type', $again['blood_type'] ?? null) === $type)>
                        <label class="btn btn-outline-primary w-100 fw-bold" for="blood_type_{{ $loop->index }}">{{ $type }}</label>
                    </div>
                @endforeach
            </div>
            @error('blood_type')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
        </fieldset>

        <div class="mb-3">
            <label for="units" class="form-label">Units needed</label>
            <input id="units" name="units" type="number" min="1" max="10" step="1" required inputmode="numeric"
                   value="{{ old('units', $again['units'] ?? 1) }}" aria-describedby="units_help"
                   class="form-control @error('units') is-invalid @enderror">
            <div id="units_help" class="form-text">1 to 10 units. Ask the hospital if you are not sure.</div>
            @error('units')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>

        <fieldset class="mb-3">
            <legend class="form-label fs-6">Urgency</legend>
            <div class="row g-2">
                <div class="col-6">
                    <input type="radio" class="btn-check" name="urgency" id="urgency_critical" value="critical"
                           required @checked(old('urgency', $again['urgency'] ?? null) === 'critical')>
                    <label class="btn btn-outline-primary w-100 fw-bold h-100 ll-urgency" for="urgency_critical">
                        <i class="bi bi-exclamation-octagon-fill" aria-hidden="true"></i> Critical
                        <small>Surgery or life-threatening</small>
                    </label>
                </div>
                <div class="col-6">
                    <input type="radio" class="btn-check" name="urgency" id="urgency_urgent" value="urgent"
                           required @checked(old('urgency', $again['urgency'] ?? null) === 'urgent')>
                    <label class="btn btn-outline-primary w-100 fw-bold h-100 ll-urgency" for="urgency_urgent">
                        <i class="bi bi-clock-fill" aria-hidden="true"></i> Urgent
                        <small>Needed within 24 hours</small>
                    </label>
                </div>
            </div>
            @error('urgency')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
        </fieldset>

        {{-- DEC-031: "Use my location" sorts hospitals by distance and picks the nearest. The location stays in the browser. --}}
        <div class="mb-3" data-nearest-hospital>
            <div class="d-flex justify-content-between align-items-end gap-2 mb-1">
                <label for="hospital_id" class="form-label mb-0">Hospital or blood bank</label>
                <button type="button" class="btn btn-sm btn-outline-danger" data-use-location>
                    <i class="bi bi-crosshair" aria-hidden="true"></i> Nearest to me
                </button>
            </div>
            <select id="hospital_id" name="hospital_id" required aria-describedby="hospital_help nearest_status"
                    class="form-select @error('hospital_id') is-invalid @enderror">
                <option value="">Choose where the blood is needed</option>
                @foreach ($hospitals as $hospital)
                    <option value="{{ $hospital->id }}" data-name="{{ $hospital->name }}"
                            data-lat="{{ $hospital->latitude }}" data-lng="{{ $hospital->longitude }}"
                            @selected((string) old('hospital_id', $again['hospital_id'] ?? '') === (string) $hospital->id)>{{ $hospital->name }}</option>
                @endforeach
            </select>
            <div id="hospital_help" class="form-text">Potential donors are found near this location.</div>
            <div id="nearest_status" class="small mt-1" data-nearest-status role="status" aria-live="polite"></div>
            @error('hospital_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>

        <div class="mb-3">
            <label for="patient_name" class="form-label">Patient name</label>
            <input id="patient_name" name="patient_name" type="text" maxlength="150" required autocomplete="off"
                   value="{{ old('patient_name', $again['patient_name'] ?? '') }}" aria-describedby="patient_help"
                   class="form-control @error('patient_name') is-invalid @enderror">
            <div id="patient_help" class="form-text">Never shown on the public tracking page.</div>
            @error('patient_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>

        <div class="mb-3">
            <label for="notes" class="form-label">Notes (optional)</label>
            <textarea id="notes" name="notes" rows="2" maxlength="500" aria-describedby="notes_help"
                      class="form-control @error('notes') is-invalid @enderror">{{ old('notes', $again['notes'] ?? '') }}</textarea>
            <div id="notes_help" class="form-text">For example, the ward or when the blood is needed.</div>
            @error('notes')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>

        <button type="submit" class="btn btn-primary btn-lg w-100">
            <i class="bi bi-send-fill" aria-hidden="true"></i> Send emergency request
        </button>
    </form>

    <p class="small text-secondary">
        <i class="bi bi-info-circle" aria-hidden="true"></i>
        LifeLine only suggests potential donors. Final compatibility and eligibility are confirmed by healthcare professionals.
    </p>
@endsection

@push('scripts')
    <script src="{{ asset('js/nearest-hospital.js') }}"></script>
@endpush
