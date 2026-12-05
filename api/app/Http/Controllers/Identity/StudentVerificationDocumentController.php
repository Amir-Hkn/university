<?php

namespace App\Http\Controllers\Identity;

use App\Enums\VerificationDocumentKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Identity\UploadVerificationDocumentRequest;
use App\Http\Resources\Identity\VerificationDocumentResource;
use App\IdentityVerification\Services\StudentVerificationDocumentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class StudentVerificationDocumentController extends Controller
{
    public function __construct(private readonly StudentVerificationDocumentService $documentService) {}

    public function index(Request $request, string $caseId): JsonResponse {
        $documents = $this->documentService->documents(
            $request->user(),
            $this->resolveCaseId($caseId),
        );

        return VerificationDocumentResource::collection($documents)->response();
    }

    public function upload(UploadVerificationDocumentRequest $request, string $caseId, string $kind): JsonResponse {
        $document = $this->documentService->upload(
            $request->user(),
            $this->resolveCaseId($caseId),
            $this->resolveKind($kind),
            $request->documentContents(),
        );

        return VerificationDocumentResource::make($document)->response()->setStatusCode(200);
    }

    public function destroy(Request $request, string $caseId, string $kind): Response {
        $this->documentService->delete(
            $request->user(),
            $this->resolveCaseId($caseId),
            $this->resolveKind($kind),
        );

        return response()->noContent();
    }

    public function download(Request $request, string $caseId, string $kind): Response {
        $document = $this->documentService->download(
            $request->user(),
            $this->resolveCaseId($caseId),
            $this->resolveKind($kind),
        );

        $extension = match ($document->mimeType) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
        };

        $filename = $document->kind->value.'.'.$extension;

        return response(
            $document->contents(),
            200,
            [
                'Content-Type' => $document->mimeType,
                'Content-Length' => (string) $document->sizeBytes,
                'Content-Disposition' => 'attachment; filename="'.$filename.'"',
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
                'Content-Security-Policy' => "default-src 'none'; sandbox",
                'Referrer-Policy' => 'no-referrer',
            ],
        );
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

    private function resolveKind(string $kind): VerificationDocumentKind {
        $documentKind = VerificationDocumentKind::tryFrom($kind);

        abort_if($documentKind === null, 404);

        return $documentKind;
    }
}
