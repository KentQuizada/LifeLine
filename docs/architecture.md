# LifeLine System Architecture

LifeLine is a single Laravel 12 application (a monolith) backed by one MariaDB/MySQL database. Phones and laptops use it through the browser; on a phone it can be installed to the home screen.

This describes the system as built (checked 2026-12-08). The map screens were removed on the instructor's request (DEC-023); location is still used, rounded to about 1 km, to sort donors by distance.

Online, the same Docker image runs on Vercel, the database is MySQL on Railway, and email goes through the Brevo HTTPS API (see `deployment.md`). On a laptop it runs with XAMPP and `php artisan serve`.

```mermaid
flowchart LR
    subgraph Client["User's phone or laptop browser"]
        Pages["Blade pages + Bootstrap 5"]
        JS["Plain JavaScript<br/>(donor list, live alert badge)"]
        Geo["Browser Geolocation API"]
    end

    subgraph Server["Laravel 12 application (lifeline/)"]
        Web["Web routes<br/>(pages and forms)"]
        Api["REST API /api/v1<br/>(JSON)"]
        Ctrl["Controllers + validation"]
        Models["Eloquent models"]
        Mail["Laravel Mail"]
    end

    DB[("MariaDB / MySQL<br/>lifeline database")]
    SMTP["Email service<br/>(Brevo API online, SMTP or log on a laptop)"]

    Pages -->|HTTP forms| Web
    JS -->|fetch JSON| Api
    Geo --> JS
    Web --> Ctrl
    Api --> Ctrl
    Ctrl --> Models
    Models -->|SQL| DB
    Ctrl --> Mail
    Mail --> SMTP
```

## Layers

| Layer | Technology | Responsibility |
|---|---|---|
| Presentation | Blade templates, Bootstrap 5, plain JavaScript | Mobile-first screens from the team's design; frontend validation |
| Application | Laravel routes and controllers | Authentication, authorization by role, backend validation, business rules |
| API | `/api/v1` JSON endpoints | Matching results, request tracking, alerts and admin chart numbers, called by the app's own JavaScript |
| Data | Eloquent models, MariaDB | Storage with PK/FK, UNIQUE, CHECK constraints (see `docs/database/erd.md`) |
| External | Browser Geolocation, Brevo email API | Approximate donor location (with permission), email notifications |

## Why this architecture

- One codebase and one database keep the project small enough for a student team to build, explain, and demo.
- The database enforces integrity rules itself, so invalid records are rejected even if application code has a bug.
- External services are free: Geolocation is built into browsers, and Brevo's free plan sends up to 300 emails a day.
