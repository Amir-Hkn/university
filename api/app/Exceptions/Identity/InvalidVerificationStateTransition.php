<?php

namespace App\Exceptions\Identity;

use App\Enums\IdentityVerificationStatus;
use DomainException;

final class InvalidVerificationStateTransition extends DomainException
{
    public function __construct(IdentityVerificationStatus $currentStatus, IdentityVerificationStatus $targetStatus) {
        parent::__construct(
            sprintf(
                'Invalid identity verification state transition from "%s" to "%s".',
                $currentStatus->value,
                $targetStatus->value,
            )
        );
    }
}
