<?php

namespace App\Authentication\Otp\Providers;

use App\Authentication\Otp\Contracts\OtpSmsSender;
use App\Authentication\Otp\Data\OtpSmsMessage;
use App\Authentication\Otp\Exceptions\OtpSmsDeliveryException;
use App\Enums\OtpPurpose;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use LogicException;
use SensitiveParameter;

final class LocalOtpSmsSender implements OtpSmsSender
{
    public const TEST_DESTINATION = '+12025550177';

    public function send(#[SensitiveParameter] OtpSmsMessage $message): void {
        $this->ensureSandboxEnabled();

        if ($message->destination !== self::TEST_DESTINATION) {
            throw new OtpSmsDeliveryException;
        }

        $stored = Cache::store('otp-sandbox')->put(
            $this->cacheKey($message->purpose),
            Crypt::encryptString($message->code()),
            config('otp.expiration_seconds'),
        );

        if (! $stored) {
            throw new OtpSmsDeliveryException;
        }
    }

    public function take(OtpPurpose $purpose): ?string
    {
        $this->ensureSandboxEnabled();
        $encryptedCode = Cache::store('otp-sandbox')->pull($this->cacheKey($purpose));

        if (! is_string($encryptedCode)) {
            return null;
        }

        return Crypt::decryptString($encryptedCode);
    }

    private function ensureSandboxEnabled(): void
    {
        if (! app()->environment('local') || config('otp.sms.driver') !== 'sandbox') {
            throw new LogicException('OTP sandbox is only available in the local environment.');
        }
    }

    private function cacheKey(OtpPurpose $purpose): string
    {
        return 'otp-sandbox:'.$purpose->value;
    }
}
