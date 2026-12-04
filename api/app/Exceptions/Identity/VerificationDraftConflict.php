<?php

namespace App\Exceptions\Identity;

use DomainException;

final class VerificationDraftConflict extends DomainException
{
    public static function currentCaseExists(): self
    {
        return new self('The student already has a current verification case.');
    }

    public static function caseIsNotDraft(): self
    {
        return new self('Only draft verification cases can be modified.');
    }
}
