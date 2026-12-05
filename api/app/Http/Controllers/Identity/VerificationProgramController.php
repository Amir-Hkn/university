<?php

namespace App\Http\Controllers\Identity;

use App\Http\Controllers\Controller;
use App\Http\Requests\Identity\VerificationHistoryRequest;
use App\Http\Resources\Identity\VerificationProgramResource;
use App\Models\AcademicProgram;
use Illuminate\Http\JsonResponse;

final class VerificationProgramController extends Controller
{
    public function __invoke(VerificationHistoryRequest $request): JsonResponse {
        $validated = $request->validated();

        $programs = AcademicProgram::query()
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(
                50,
                ['id', 'code', 'name', 'degree_level'],
                'page',
                (int) ($validated['page'] ?? 1),
            );

        return VerificationProgramResource::collection(
            $programs
        )->response();
    }
}
