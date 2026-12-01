<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use App\Authentication\Services\RefreshTokenService;
use App\Authentication\Otp\Services\OtpMaintenanceService;
use App\Authentication\Otp\Providers\LocalOtpSmsSender;
use App\Enums\OtpPurpose;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::call(function () {
    $maintenance = app(OtpMaintenanceService::class);
    $maintenance->invalidateExpiredChallenges();
    $maintenance->deleteExpiredIpLimits();
})->name('otp-maintenance')->everyMinute();

Artisan::command('otp:sandbox:read {purpose}', function () {
    if (! app()->environment('local') || config('otp.sms.driver') !== 'sandbox') {
        $this->error('OTP sandbox is disabled.');

        return 1;
    }

    $purpose = OtpPurpose::tryFrom($this->argument('purpose'));

    if ($purpose === null) {
        $this->error('Invalid OTP purpose.');

        return 1;
    }

    $code = app(LocalOtpSmsSender::class)->take($purpose);

    if ($code === null) {
        $this->error('No available OTP.');

        return 1;
    }

    $this->line($code);

    return 0;
})->purpose('Read a local sandbox OTP for manual testing');
