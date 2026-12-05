<?php

namespace App\Domain\Identity\DTOs;

final readonly class ValidatedIdentityImage
{
    public function __construct(
        public string $mimeType,
        public string $extension,
        public int $sizeBytes,
        public int $width,
        public int $height,
    ) {}
}
