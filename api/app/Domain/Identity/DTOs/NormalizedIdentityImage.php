<?php

namespace App\Domain\Identity\DTOs;

use LogicException;
use SensitiveParameter;

final readonly class NormalizedIdentityImage
{
    public function __construct(public ValidatedIdentityImage $metadata, #[SensitiveParameter] private string $contents) {}

    public function contents(): string
    {
        return $this->contents;
    }

    public function __debugInfo(): array
    {
        return [
            'metadata' => $this->metadata,
            'contents' => '[REDACTED]',
        ];
    }

    public function __serialize(): array
    {
        throw new LogicException('Identity image contents must not be serialized.');
    }
}
