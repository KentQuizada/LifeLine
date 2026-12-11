<?php

namespace App\Providers;

use App\Models\BloodRequest;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\Cache;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Symfony\Component\Mailer\Bridge\Brevo\Transport\BrevoTransportFactory;
use Symfony\Component\Mailer\Transport\Dsn;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Used by registration and password reset.
        Password::defaults(fn () => Password::min(8)->letters()->numbers());

        // Own counter for the registration POSTs (slows down email/mobile "already taken" enumeration).
        RateLimiter::for('registration', fn (Request $request) => Limit::perMinute(20)->by($request->ip()));

        // Per-IP ceiling on login POSTs, on top of LoginController's 5 tries per account: stops one
        // address from trying a few passwords against many accounts.
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(30)->by($request->ip())
            ->response(fn () => back()
                ->withErrors(['login' => 'Too many login attempts from this network. Try again in a minute.'])
                ->onlyInput('login')));

        // Email through Brevo's web API (DEC-025): works on hosts that block SMTP, such as Railway's Trial plan.
        Mail::extend('brevo', fn () => (new BrevoTransportFactory)->create(
            new Dsn('brevo+api', 'default', config('services.brevo.key'))
        ));

        // Pagination links styled for Bootstrap instead of Tailwind.
        Paginator::useBootstrapFive();

        // DEC-032: the free hosts run no scheduler, so after a web page has been sent (the visitor never waits),
        // close the requests that found no donor in time, at most once every 10 minutes per server.
        // Not in the console or the tests: there the lifeline:expire-requests command does it.
        if (! $this->app->runningInConsole()) {
            $this->app->terminating(function () {
                try {
                    if (Cache::add('lifeline:expire-requests', true, now()->addMinutes(10))) {
                        BloodRequest::expireStale();
                    }
                } catch (\Throwable $exception) {
                    report($exception);
                }
            });
        }

        // Online (APP_ENV=production) every link and form uses https, even behind the host's proxy.
        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }
    }
}
