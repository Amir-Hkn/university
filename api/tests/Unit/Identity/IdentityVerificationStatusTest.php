<?php

use App\Enums\IdentityVerificationStatus as Status;
use App\Exceptions\Identity\InvalidVerificationStateTransition;

it('enforces valid identity verification state transitions', function (
    Status $currentStatus,
    Status $targetStatus,
    bool $allowed,
) {
    expect(
        $currentStatus->canTransitionTo($targetStatus)
    )->toBe($allowed);

    if ($allowed) {
        expect(
            fn () => $currentStatus->assertCanTransitionTo($targetStatus)
        )->not->toThrow(InvalidVerificationStateTransition::class);
    } else {
        expect(
            fn () => $currentStatus->assertCanTransitionTo($targetStatus)
        )->toThrow(InvalidVerificationStateTransition::class);
    }
})->with([
    'draft to draft' => [
        Status::Draft, Status::Draft, false,
    ],
    'draft to submitted' => [
        Status::Draft, Status::Submitted, true,
    ],
    'draft to approved' => [
        Status::Draft, Status::Approved, false,
    ],
    'draft to rejected' => [
        Status::Draft, Status::Rejected, false,
    ],
    'submitted to draft' => [
        Status::Submitted, Status::Draft, false,
    ],
    'submitted to submitted' => [
        Status::Submitted, Status::Submitted, false,
    ],
    'submitted to approved' => [
        Status::Submitted, Status::Approved, true,
    ],
    'submitted to rejected' => [
        Status::Submitted, Status::Rejected, true,
    ],
    'approved to draft' => [
        Status::Approved, Status::Draft, false,
    ],
    'approved to submitted' => [
        Status::Approved, Status::Submitted, false,
    ],
    'approved to approved' => [
        Status::Approved, Status::Approved, false,
    ],
    'approved to rejected' => [
        Status::Approved, Status::Rejected, false,
    ],
    'rejected to draft' => [
        Status::Rejected, Status::Draft, false,
    ],
    'rejected to submitted' => [
        Status::Rejected, Status::Submitted, false,
    ],
    'rejected to approved' => [
        Status::Rejected, Status::Approved, false,
    ],
    'rejected to rejected' => [
        Status::Rejected, Status::Rejected, false,
    ],
]);

it('identifies terminal verification states', function (
    Status $status,
    bool $terminal,
) {
    expect($status->isTerminal())->toBe($terminal);
})->with([
    'draft' => [Status::Draft, false],
    'submitted' => [Status::Submitted, false],
    'approved' => [Status::Approved, true],
    'rejected' => [Status::Rejected, true],
]);

it('provides a descriptive exception for invalid transitions', function () {
    expect(
        fn () => Status::Draft->assertCanTransitionTo(Status::Approved)
    )->toThrow(
        InvalidVerificationStateTransition::class,
        'Invalid identity verification state transition from "draft" to "approved".',
    );
});
