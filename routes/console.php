<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment('Make something beautiful.');
})->purpose('Display an inspiring quote');

// IMPORTANT: PayMongo sessions do not expire automatically.
// This command asks PayMongo to expire the checkout and only then releases
// the dress hold. Run `php artisan schedule:work` while testing locally.
Schedule::command('borrow:expire-unpaid')->everyMinute()->withoutOverlapping();
