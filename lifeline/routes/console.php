<?php

use App\Models\User;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Used when the app starts online (docker/start.sh): adds the sample and demo data only to an empty
// database, so restarting or redeploying never duplicates or wipes data.
Artisan::command('lifeline:seed-if-empty', function () {
    if (User::query()->exists()) {
        $this->info('The database already has users; sample data not added.');

        return;
    }

    $this->call('db:seed', ['--force' => true]);
})->purpose('Add the sample and demo data when the database is empty');

// DEC-029: make this app's own key pair for phone push notifications. Put the two lines in .env (local) or
// the hosting settings (online). On Windows PHP, set OPENSSL_CONF first (docs/deployment.md).
Artisan::command('lifeline:vapid-keys', function () {
    try {
        $keys = \Minishlink\WebPush\VAPID::createVapidKeys();
    } catch (\Throwable $exception) {
        $this->error('Could not create the keys: '.$exception->getMessage());
        $this->line('On Windows, set OPENSSL_CONF to PHP\'s extras\ssl\openssl.cnf and try again.');

        return 1;
    }

    $this->line('VAPID_PUBLIC_KEY='.$keys['publicKey']);
    $this->line('VAPID_PRIVATE_KEY='.$keys['privateKey']);
    $this->comment('Keep the private key secret. Changing the keys turns push off on every device until users turn it on again.');

    return 0;
})->purpose('Create the key pair for phone push notifications');
