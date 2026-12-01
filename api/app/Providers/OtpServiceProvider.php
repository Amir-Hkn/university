<?php

namespace App\Providers;

use App\Authentication\Otp\Contracts\OtpSmsSender;
use App\Authentication\Otp\Providers\FakeOtpSmsSender;
use App\Authentication\Otp\Services\OtpSecretVerifier;
use Illuminate\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use LogicException;
use App\Authentication\Otp\Providers\LocalOtpSmsSender;

final class OtpServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(
            OtpSecretVerifier::class,
            function (Application $app): OtpSecretVerifier {
                $key = $app['config']->get('otp.hmac_key');
                return new OtpSecretVerifier(is_string($key) ? $key : null);
            },
        );

        $this->app->scoped(
            OtpSmsSender::class,
            function (Application $app): OtpSmsSender {
                $driver = $app['config']->get('otp.sms.driver');

                if ($driver === 'sandbox') {
                    if (! $app->environment('local')) {
                        throw new LogicException(
                            'OTP sandbox is only available in the local environment.',
                        );
                    }

                    return new LocalOtpSmsSender;
                }

                if ($driver === 'fake') {
                    if (! $app->environment('local', 'testing')) {
                        throw new LogicException('Fake OTP SMS sender is not allowed in this environment.');
                    }
                    return new FakeOtpSmsSender;
                }
                throw new LogicException('No supported OTP SMS driver is configured.');
            },
        );
    }
}
