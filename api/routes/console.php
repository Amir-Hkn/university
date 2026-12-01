<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use App\Authentication\Services\RefreshTokenService;
use App\Authentication\Otp\Services\OtpMaintenanceService;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::call(function () {
    $maintenance = app(OtpMaintenanceService::class);
    $maintenance->invalidateExpiredChallenges();
    $maintenance->deleteExpiredIpLimits();
})->name('otp-maintenance')->everyMinute();
