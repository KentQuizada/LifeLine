@extends('layouts.app')

@section('title', 'Request '.$bloodRequest->reference_number)

@section('content')
    @if (session('submitted'))
        {{-- Design D2: shown once, right after the request is sent. --}}
        <section class="card card-body text-center mb-3 py-4">
            <div class="mb-3">
                <span class="ll-slide-icon is-green" aria-hidden="true"><i class="bi bi-check-lg"></i></span>
            </div>
            <h1 class="h3 fw-bold mb-1">Request sent!</h1>
            <p class="text-secondary mb-3">Keep this reference number to track your request.</p>
            <p class="ll-reference ll-reference-box mb-0">{{ $bloodRequest->reference_number }}</p>
        </section>
    @else
        <h1 class="h4 fw-bold">Blood request</h1>
    @endif

    <div class="card shadow-sm mb-3">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-start gap-2 mb-3">
                <div>
                    <div class="small text-secondary">Reference number</div>
                    <div class="fw-bold font-monospace">{{ $bloodRequest->reference_number }}</div>
                </div>
                @include('partials.request-status', ['status' => $bloodRequest->status])
            </div>

            <dl class="row small mb-0">
                <dt class="col-5">Blood type</dt>
                <dd class="col-7">{{ $bloodRequest->blood_type }}</dd>
                <dt class="col-5">Units</dt>
                <dd class="col-7">{{ $bloodRequest->units }}</dd>
                <dt class="col-5">Urgency</dt>
                <dd class="col-7">{{ ucfirst($bloodRequest->urgency) }}</dd>
                <dt class="col-5">Hospital</dt>
                <dd class="col-7">
                    {{ $bloodRequest->hospital->name }}
                    @include('partials.hospital-links', ['hospital' => $bloodRequest->hospital])
                </dd>
                <dt class="col-5">Patient</dt>
                <dd class="col-7">{{ $bloodRequest->patient_name }}</dd>
                @if ($bloodRequest->notes)
                    <dt class="col-5">Notes</dt>
                    <dd class="col-7">{{ $bloodRequest->notes }}</dd>
                @endif
                <dt class="col-5">Submitted</dt>
                <dd class="col-7 mb-0">{{ $bloodRequest->created_at->format('M j, Y g:i A') }}</dd>
            </dl>
            @if ($expiresAt = $bloodRequest->expiresAt())
                {{-- DEC-032 --}}
                <p class="small text-secondary mt-2 mb-0" data-expires-at>
                    <i class="bi bi-hourglass-split" aria-hidden="true"></i>
                    If no donor accepts, this request closes by itself on {{ $expiresAt->format('M j, g:i A') }}.
                    Tap <strong>Find more donors</strong> to reach more people.
                </p>
            @endif
        </div>
    </div>

    @if (in_array($bloodRequest->status, \App\Models\BloodRequest::LOOKING_FOR_DONORS, true))
        {{-- DEC-032: spread the word (Messenger, Facebook, SMS). The patient's name is never shared. --}}
        <div class="d-grid mb-3" data-share-request
             data-title="Blood needed: {{ $bloodRequest->blood_type }}"
             data-text="{{ $bloodRequest->blood_type }} blood needed, {{ $bloodRequest->units }} {{ \Illuminate\Support\Str::plural('unit', $bloodRequest->units) }} ({{ ucfirst($bloodRequest->urgency) }}) at {{ $bloodRequest->hospital->name }}, Butuan City. Can you donate or share? Track it on LifeLine, reference {{ $bloodRequest->reference_number }}:"
             data-url="{{ route('track', ['reference' => $bloodRequest->reference_number]) }}">
            <button type="button" class="btn btn-primary">
                <i class="bi bi-share-fill" aria-hidden="true"></i> Share this request
            </button>
            <div class="small text-secondary text-center mt-1" data-share-status role="status" aria-live="polite">
                Shares the blood type, hospital and tracking link only, never the patient's name.
            </div>
        </div>
    @else
        <div class="d-grid mb-3">
            <a href="{{ route('requests.create', ['again' => $bloodRequest->id]) }}" class="btn btn-outline-primary">
                <i class="bi bi-arrow-repeat" aria-hidden="true"></i> Send this request again
            </a>
        </div>
    @endif

    <h2 class="ll-section-label">Status history</h2>
    <ol class="list-group list-group-numbered shadow-sm mb-3">
        @foreach ($bloodRequest->history as $entry)
            <li class="list-group-item">
                <span class="fw-semibold">{{ \App\Models\BloodRequest::STATUS_LABELS[$entry->new_status] }}</span>
                <div class="small text-secondary">
                    {{ $entry->created_at->format('M j, Y g:i A') }}@if ($entry->remarks) · {{ $entry->remarks }}@endif
                </div>
            </li>
        @endforeach
    </ol>

    <h2 class="ll-section-label">Potential donors</h2>
    <div id="matches" class="mb-2" aria-live="polite" data-api="{{ route('api.requests.matches', $bloodRequest->id) }}">
        <p class="small text-secondary">Loading potential donors…</p>
    </div>
    <noscript>
        <div class="alert alert-secondary small">Turn on JavaScript to see potential donors.</div>
    </noscript>

    @if (in_array($bloodRequest->status, \App\Models\BloodRequest::LOOKING_FOR_DONORS, true))
        <form method="POST" action="{{ route('requests.matches.store', $bloodRequest->id) }}" class="mb-3" data-submit-once>
            @csrf
            <button type="submit" class="btn btn-outline-primary w-100">
                <i class="bi bi-search" aria-hidden="true"></i> Find more donors
            </button>
        </form>
    @endif

    @if ($bloodRequest->canChangeTo('fulfilled') || $bloodRequest->canChangeTo('cancelled'))
        <div class="d-grid gap-2 mb-3">
            @if ($bloodRequest->canChangeTo('fulfilled'))
                <form method="POST" action="{{ route('requests.status', $bloodRequest->id) }}"
                      onsubmit="return confirm('Mark this request as fulfilled? This cannot be undone.')">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="status" value="fulfilled">
                    <button type="submit" class="btn btn-success w-100">
                        <i class="bi bi-check2-circle" aria-hidden="true"></i> Mark fulfilled
                    </button>
                </form>
            @endif
            @if ($bloodRequest->canChangeTo('cancelled'))
                <form method="POST" action="{{ route('requests.status', $bloodRequest->id) }}"
                      onsubmit="return confirm('Cancel this request? This cannot be undone.')">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="status" value="cancelled">
                    <button type="submit" class="btn btn-outline-danger w-100">
                        <i class="bi bi-x-circle" aria-hidden="true"></i> Cancel request
                    </button>
                </form>
            @endif
        </div>
    @endif

    <p class="text-center">
        <a href="{{ route('track', ['reference' => $bloodRequest->reference_number]) }}">Public tracking page</a>
        · <a href="{{ route('requests.index') }}">All my requests</a>
    </p>

    <p class="small text-secondary">
        <i class="bi bi-info-circle" aria-hidden="true"></i>
        LifeLine only suggests potential donors. Final compatibility and eligibility are confirmed by healthcare professionals.
    </p>

    <script src="{{ asset('js/matches.js') }}" defer></script>
    <script src="{{ asset('js/share-request.js') }}" defer></script>
@endsection
