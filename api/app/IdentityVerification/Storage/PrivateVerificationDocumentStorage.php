<?php

namespace App\IdentityVerification\Storage;

use App\Domain\Identity\DTOs\NormalizedIdentityImage;
use App\Domain\Identity\Validators\IdentityDocumentImageValidator;
use App\Enums\VerificationDocumentKind;
use App\Models\VerificationDocument;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

final class PrivateVerificationDocumentStorage
{
    private const DISK = 'identity_documents';

    public function write(int $caseId, VerificationDocumentKind $kind, NormalizedIdentityImage $image): string {
        $extension = $image->metadata->extension;

        $key = sprintf(
            'identity-verifications/%d/%s/%s.%s',
            $caseId,
            $kind->value,
            bin2hex(random_bytes(16)),
            $extension,
        );

        $this->assertValidKey($caseId, $kind, $key);

        $disk = Storage::disk(self::DISK);

        if ($disk->exists($key)) {
            throw new RuntimeException('A document storage key collision occurred.');
        }

        try {
            if (! $disk->put($key, $image->contents(), ['visibility' => 'private'])) {
                throw new RuntimeException('Unable to store the verification document.');
            }

            if (
                $disk->size($key)
                !== $image->metadata->sizeBytes
            ) {
                throw new RuntimeException('Stored document size verification failed.');
            }

            return $key;
        } catch (Throwable $exception) {
            $this->deleteBestEffort(
                $caseId,
                $kind,
                $key,
            );

            throw $exception;
        }
    }

    public function read(VerificationDocument $document): string {
        $this->assertValidKey(
            $document->case_id,
            $document->kind,
            $document->storage_key,
        );

        $maximumSize = IdentityDocumentImageValidator::MAX_FILE_SIZE_BYTES;

        if ($document->size_bytes < 1 || $document->size_bytes > $maximumSize) {
            throw new RuntimeException('Invalid stored document size.');
        }

        $expectedExtension = match ($document->mime_type) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            default => throw new RuntimeException(
                'Invalid stored document MIME type.',
            ),
        };

        if (! str_ends_with($document->storage_key, '.'.$expectedExtension)) {
            throw new RuntimeException('Stored document format verification failed.');
        }

        $stream = Storage::disk(self::DISK)->readStream($document->storage_key);

        if (! is_resource($stream)) {
            throw new RuntimeException('Unable to read the verification document.');
        }

        try {
            $contents = stream_get_contents(
                $stream,
                $maximumSize + 1,
            );

            if (! is_string($contents) || strlen($contents) !== $document->size_bytes) {
                throw new RuntimeException('Stored document size verification failed.');
            }

            return $contents;
        } finally {
            fclose($stream);
        }
    }

    public function assertValidKey(int $caseId, VerificationDocumentKind $kind, string $key): void {
        $prefix = sprintf(
            'identity-verifications/%d/%s/',
            $caseId,
            $kind->value,
        );

        $pattern = '~\A' .preg_quote($prefix, '~') .'[a-f0-9]{32}\.(jpg|png)\z~';

        if ($caseId < 1 || preg_match($pattern, $key) !== 1) {
            throw new RuntimeException('Invalid verification document storage key.');
        }
    }

    public function deleteBestEffort(int $caseId, VerificationDocumentKind $kind, string $key): bool {
        try {
            $this->assertValidKey($caseId, $kind, $key);

            $disk = Storage::disk(self::DISK);

            if (! $disk->exists($key)) {
                return true;
            }

            if (! $disk->delete($key)) {
                throw new RuntimeException('Unable to remove the verification document.');
            }

            return true;
        } catch (Throwable $exception) {
            $this->reportCleanupFailure($caseId);

            return false;
        }
    }

    private function reportCleanupFailure(int $caseId): void
    {
        try {
            Log::warning(
                'Verification document cleanup requires reconciliation.',
                ['case_id' => $caseId],
            );
        } catch (Throwable) {
            // Logging failure must not invalidate committed data.
        }
    }
}
