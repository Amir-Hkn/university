<?php

use App\Enums\VerificationReviewDecision;

it('requires a reason for rejection', function () {
    expect(
        VerificationReviewDecision::Rejected->requiresReason()
    )->toBeTrue();
});

it('does not require a reason for approval', function () {
    expect(
        VerificationReviewDecision::Approved->requiresReason()
    )->toBeFalse();
});
