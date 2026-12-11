<?php

// LifeLine rules that the team may tune. Eligibility numbers must trace to a cited source (DEC-008).
return [

    // Design B2: the last donation "must be 3+ months ago to be eligible".
    // Source: Philippine Red Cross, "Give blood" (https://redcross.org.ph/give-blood/, read 2026-11-17):
    // "A healthy individual may donate every three months." Source S05 in docs/thesis/source-matrix.md.
    'donation_interval_months' => 3,

    // How many of the nearest eligible donors one matching run adds (DEC-016).
    'match_limit' => 10,

    // DEC-032: a request still "Looking for donors" this many hours after its last status change closes by
    // itself as Expired, so the map and the donors' alerts show only needs that are still current. The
    // requester is told and can send it again with one tap. Requests with an accepted donor never expire.
    // 0 turns this off.
    'request_expiry_hours' => (int) env('REQUEST_EXPIRY_HOURS', 72),

    // Live map (DEC-030, Google Maps). Default centre when the browser location is unknown: Butuan City.
    // The page asks for fresh data every refresh_seconds while it is open and visible.
    'map' => [
        'center' => ['latitude' => 8.95, 'longitude' => 125.54],
        'donor_limit' => 50,
        'refresh_seconds' => 30,
    ],

    // Donor locations must fall inside this box (the Philippines), rounded to 2 decimals (~1 km, DEC-004).
    'location_bounds' => [
        'latitude' => [4.5, 21.5],
        'longitude' => [116.0, 127.0],
    ],

    // Password for the sample and demo accounts made by the seeder. Locally it is "password"; online,
    // set SEED_PASSWORD so strangers cannot log in as the demo admin (docs/deployment.md).
    'seed_password' => env('SEED_PASSWORD', 'password'),

    // DEC-024: the free online host cannot send email (Railway blocks SMTP on its Trial plan), so online
    // new accounts count as verified at sign-up. Keep it off wherever real email works.
    'auto_verify_email' => (bool) env('AUTO_VERIFY_EMAIL', false),

    // The 6-digit email verification code: how long it works, and how many wrong tries it allows before
    // the user must send a new one (5 tries out of a million codes makes guessing hopeless).
    'email_code_minutes' => 15,
    'email_code_max_attempts' => 5,

    // Demo and sample accounts use made-up addresses (@lifeline.test, @example.com). Emailing them only
    // bounces, and many bounces can get the Brevo account suspended, so alerts reach them in-app only.
    // The tests turn this off (phpunit.xml) because the factories use example.com addresses.
    'skip_email_to_test_domains' => (bool) env('SKIP_EMAIL_TO_TEST_DOMAINS', true),

];
