<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use App\Authentication\Services\RefreshTokenService;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('sanctum:prune-expired --hours=24')->daily();

Schedule::call(function () {
    app(RefreshTokenService::class)
        ->pruneExpiredFamilies();
})->name('prune-expired-refresh-token-families')->daily();
