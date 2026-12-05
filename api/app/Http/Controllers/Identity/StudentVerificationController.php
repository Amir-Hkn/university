<?php

namespace App\Http\Controllers\Identity;

use App\Http\Controllers\Controller;
use App\Http\Requests\Identity\CreateVerificationDraftRequest;
use App\Http\Requests\Identity\UpdateVerificationDraftRequest;
use App\Http\Requests\Identity\VerificationHistoryRequest;
use App\Http\Resources\Identity\IdentityVerificationCaseResource;
use App\IdentityVerification\Services\StudentVerificationDraftService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class StudentVerificationController extends Controller
{
    public function __construct(private readonly StudentVerificationDraftService $draftService) {}

    public function index(VerificationHistoryRequest $request): JsonResponse {
        $validated = $request->validated();

        $history = $this->draftService->history(
            $request->user(),
            (int) ($validated['page'] ?? 1),
        );

        return IdentityVerificationCaseResource::collection(
            $history
        )->response();
    }

    public function store(CreateVerificationDraftRequest $request): JsonResponse {
        $verificationCase = $this->draftService->create(
            $request->user(),
        );

        return IdentityVerificationCaseResource::make(
            $verificationCase
        )->response()->setStatusCode(201);
    }

    public function show(Request $request, string $caseId): JsonResponse {
        $verificationCase = $this->draftService->find(
            $request->user(),
            $this->resolveCaseId($caseId),
        );

        return IdentityVerificationCaseResource::make(
            $verificationCase
        )->response();
    }

    public function update(UpdateVerificationDraftRequest $request, string $caseId): JsonResponse {
        $verificationCase = $this->draftService->update(
            $request->user(),
            $this->resolveCaseId($caseId),
            $request->validated(),
        );

        return IdentityVerificationCaseResource::make(
            $verificationCase
        )->response();
    }

    private function resolveCaseId(string $caseId): int
    {
        $id = filter_var(
            $caseId,
            FILTER_VALIDATE_INT,
            [
                'options' => [
                    'min_range' => 1,
                ],
            ],
        );

        abort_if($id === false, 404);

        return $id;
    }
}
