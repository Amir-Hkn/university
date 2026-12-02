<?php

namespace App\Enums;

use App\Exceptions\Identity\InvalidVerificationStateTransition;

enum IdentityVerificationStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Approved = 'approved';
    case Rejected = 'rejected';

    public function canTransitionTo(self $targetStatus): bool
    {
        return match ($this) {
            self::Draft => $targetStatus === self::Submitted,

            self::Submitted => in_array(
                $targetStatus,
                [self::Approved, self::Rejected],
                true,
            ),

            self::Approved,
            self::Rejected => false,
        };
    }

    public function assertCanTransitionTo(self $targetStatus): void
    {
        if (! $this->canTransitionTo($targetStatus)) {
            throw new InvalidVerificationStateTransition($this, $targetStatus);
        }
    }

    public function isTerminal(): bool
    {
        return match ($this) {
            self::Approved,
            self::Rejected => true,

            self::Draft,
            self::Submitted => false,
        };
    }
}
