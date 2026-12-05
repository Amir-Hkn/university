<?php

namespace App\IdentityVerification\DTOs;

use App\Enums\VerificationDocumentKind;
use LogicException;
use SensitiveParameter;

final readonly class VerificationDocumentDownload
{
    public function __construct(public VerificationDocumentKind $kind, public string $mimeType, public int $sizeBytes, #[SensitiveParameter] private string $contents) {}

    public function contents(): string
    {
        return $this->contents;
    }

    public function __debugInfo(): array
    {
        return [
            'kind' => $this->kind->value,
            'mime_type' => $this->mimeType,
            'size_bytes' => $this->sizeBytes,
            'contents' => '[REDACTED]',
        ];
    }

    public function __serialize(): array
    {
        throw new LogicException('Verification document contents must not be serialized.');
    }
}
