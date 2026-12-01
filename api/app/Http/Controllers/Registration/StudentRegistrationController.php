<?php

namespace App\Http\Controllers\Registration;

use App\Http\Controllers\Controller;
use App\Http\Requests\Registration\StudentRegistrationRequest;
use App\Registration\Services\StudentRegistrationService;
use Illuminate\Http\JsonResponse;

final class StudentRegistrationController extends Controller
{
    public function __invoke(StudentRegistrationRequest $request, StudentRegistrationService $registrationService): JsonResponse {
        $validated = $request->validated();

        $user = $registrationService->register(
            contextId: $validated['context_id'],
            mobile: $validated['mobile'],
            code: $validated['code'],
        );

        if ($user === null) {
            return response()->json([
                'message' => 'Unable to complete student registration.',
            ], 422)->header(
                'Cache-Control',
                'private, no-store',
            );
        }

        return response()->json([
            'message' => 'Student account created.',
        ], 201)->header(
            'Cache-Control',
            'private, no-store',
        );
    }
}
