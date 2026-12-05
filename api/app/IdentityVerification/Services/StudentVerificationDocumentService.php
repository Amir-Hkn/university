<?php

namespace App\IdentityVerification\Services;

use App\Domain\Identity\Services\IdentityDocumentImageNormalizer;
use App\Enums\IdentityVerificationStatus;
use App\Enums\VerificationDocumentKind;
use App\Exceptions\Identity\VerificationDraftConflict;
use App\IdentityVerification\DTOs\VerificationDocumentDownload;
use App\IdentityVerification\Storage\PrivateVerificationDocumentStorage;
use App\Models\IdentityVerificationCase;
use App\Models\User;
use App\Models\VerificationDocument;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use LogicException;
use SensitiveParameter;
use Throwable;

final class StudentVerificationDocumentService
{
    public function __construct(private readonly StudentVerificationDraftService $draftService, private readonly IdentityDocumentImageNormalizer $normalizer, private readonly PrivateVerificationDocumentStorage $storage) {}

    public function upload(User $actor, int $caseId, VerificationDocumentKind $kind, #[SensitiveParameter] string $contents): VerificationDocument {
        $this->ensureOutermostTransaction();

        // Preflight authorization before expensive image processing.
        $student = User::query()->findOrFail($actor->getKey());

        $case = $this->draftService->find(
            $student,
            $caseId,
        );

        $this->authorizeMutation($student, $case);

        // Image processing happens outside the database transaction.
        $image = $this->normalizer->normalize($contents);

        $newKey = null;
        $oldKey = null;
        $bodyCompleted = false;

        try {
            $document = DB::transaction(
                function () use (
                    $actor,
                    $caseId,
                    $kind,
                    $image,
                    &$newKey,
                    &$oldKey,
                    &$bodyCompleted,
                ): VerificationDocument {
                    $case = $this->lockCase(
                        $actor,
                        $caseId,
                        true,
                    );

                    $document = $case->documents()
                        ->where('kind', $kind->value)
                        ->lockForUpdate()
                        ->first();

                    if ($document !== null) {
                        $oldKey = $document->storage_key;

                        $this->storage->assertValidKey(
                            $caseId,
                            $kind,
                            $oldKey,
                        );
                    }

                    $newKey = $this->storage->write(
                        $caseId,
                        $kind,
                        $image,
                    );

                    $document ??= new VerificationDocument;

                    $document->case_id = $caseId;
                    $document->kind = $kind;
                    $document->storage_key = $newKey;
                    $document->mime_type = $image->metadata->mimeType;
                    $document->size_bytes = $image->metadata->sizeBytes;
                    $document->created_at = now();

                    if (! $document->save()) {
                        throw new LogicException('Unable to persist the verification document.');
                    }

                    $bodyCompleted = true;

                    return $document;
                },
                attempts: 1,
            );
        } catch (Throwable $exception) {
            if ($newKey !== null && ! $bodyCompleted) {
                // Commit was not reached by this transaction.
                $this->storage->deleteBestEffort(
                    $caseId,
                    $kind,
                    $newKey,
                );
            } elseif ($newKey !== null) {
                // Commit may have succeeded despite the exception.
                $this->reportUncertainCommit($caseId);
            }

            throw $exception;
        }

        // The new document reference is committed.
        // Never delete the previous file before this point.
        if ($oldKey !== null) {
            $this->storage->deleteBestEffort(
                $caseId,
                $kind,
                $oldKey,
            );
        }

        return $document;
    }

    public function delete(User $actor, int $caseId, VerificationDocumentKind $kind): void {
        $this->ensureOutermostTransaction();

        $storageKey = DB::transaction(
            function () use ($actor, $caseId, $kind): string {
                $case = $this->lockCase(
                    $actor,
                    $caseId,
                    true,
                );

                $document = $case->documents()->where('kind', $kind->value)->lockForUpdate()->firstOrFail();

                $storageKey = $document->storage_key;

                $this->storage->assertValidKey(
                    $caseId,
                    $kind,
                    $storageKey,
                );

                if ($document->delete() !== true) {
                    throw new LogicException('Unable to delete the verification document record.');
                }

                return $storageKey;
            },
            attempts: 1,
        );

        // Remove the physical file only after commit.
        $this->storage->deleteBestEffort(
            $caseId,
            $kind,
            $storageKey,
        );
    }

    public function documents(User $actor, int $caseId): Collection {
        return DB::transaction(function () use ($actor, $caseId) {
            $case = $this->lockCase(
                $actor,
                $caseId,
                false,
            );

            return $case->documents()->orderBy('kind')->get();
        });
    }

    public function download(User $actor, int $caseId, VerificationDocumentKind $kind): VerificationDocumentDownload {
        return DB::transaction(
            function () use ($actor, $caseId, $kind): VerificationDocumentDownload {
                $case = $this->lockCase($actor, $caseId, false);

                $document = $case->documents()->where('kind', $kind->value)->lockForUpdate()->firstOrFail();

                $contents = $this->storage->read($document);

                return new VerificationDocumentDownload(
                    kind: $document->kind,
                    mimeType: $document->mime_type,
                    sizeBytes: $document->size_bytes,
                    contents: $contents,
                );
            },
            attempts: 1,
        );
    }

    private function lockCase(User $actor, int $caseId, bool $mutation): IdentityVerificationCase {
        $student = User::query()->lockForUpdate()->findOrFail($actor->getKey());

        Gate::forUser($student)->authorize('viewAny', IdentityVerificationCase::class);

        $case = $student->identityVerificationCases()->lockForUpdate()->findOrFail($caseId);

        if ($mutation) {
            $this->authorizeMutation($student, $case);
        } else {
            Gate::forUser($student)->authorize(
                'view',
                $case,
            );
        }

        return $case;
    }

    private function authorizeMutation(
        User $student, IdentityVerificationCase $case): void {
        Gate::forUser($student)->authorize(
            'update',
            $case,
        );

        if ($case->status !== IdentityVerificationStatus::Draft) {
            throw VerificationDraftConflict::caseIsNotDraft();
        }
    }

    private function ensureOutermostTransaction(): void
    {
        if (DB::transactionLevel() !== 0) {
            throw new LogicException('Document mutations require an outermost transaction.');
        }
    }

    private function reportUncertainCommit(int $caseId): void
    {
        try {
            Log::warning(
                'Verification document commit outcome requires reconciliation.',
                ['case_id' => $caseId],
            );
        } catch (Throwable) {
            // Preserve files even when reporting is unavailable.
        }
    }
}
