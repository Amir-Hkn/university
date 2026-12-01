<?php

namespace App\Authentication\Otp\Providers;

use App\Authentication\Otp\Contracts\OtpSmsSender;
use App\Authentication\Otp\Data\OtpSmsMessage;
use App\Authentication\Otp\Exceptions\OtpSmsDeliveryException;
use SensitiveParameter;

final class FakeOtpSmsSender implements OtpSmsSender
{
    /**
     * @var list<OtpSmsMessage>
     */
    private array $sentMessages = [];

    private bool $shouldFailNextSend = false;

    public function send(#[SensitiveParameter] OtpSmsMessage $message): void {
        if ($this->shouldFailNextSend) {
            $this->shouldFailNextSend = false;

            throw new OtpSmsDeliveryException;
        }

        $this->sentMessages[] = $message;
    }

    /**
     * @return list<OtpSmsMessage>
     */
    public function sentMessages(): array
    {
        return $this->sentMessages;
    }

    public function failNextSend(): void
    {
        $this->shouldFailNextSend = true;
    }
}
