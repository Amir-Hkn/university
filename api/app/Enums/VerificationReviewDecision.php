<?php

namespace App\Enums;

enum VerificationReviewDecision: string
{
    case Approved = 'approved';
    case Rejected = 'rejected';

    public function requiresReason(): bool
    {
        return $this === self::Rejected;
    }
}
