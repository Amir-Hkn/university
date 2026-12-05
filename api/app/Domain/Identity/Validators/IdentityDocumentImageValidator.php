<?php

namespace App\Domain\Identity\Validators;

use App\Domain\Identity\DTOs\ValidatedIdentityImage;
use App\Exceptions\Identity\InvalidVerificationDocument;
use finfo;
use GdImage;
use LogicException;
use SensitiveParameter;

final class IdentityDocumentImageValidator
{
    public const MAX_FILE_SIZE_BYTES = 5 * 1024 * 1024;

    public const MAX_WIDTH = 6000;

    public const MAX_HEIGHT = 6000;

    public const MAX_PIXELS = 16_000_000;

    private const SUPPORTED_TYPES = [
        'image/jpeg' => [
            'extension' => 'jpg',
            'image_type' => IMAGETYPE_JPEG,
        ],
        'image/png' => [
            'extension' => 'png',
            'image_type' => IMAGETYPE_PNG,
        ],
    ];

    public function validate(#[SensitiveParameter] string $contents): ValidatedIdentityImage {
        $sizeBytes = strlen($contents);

        $this->validateFileSize($sizeBytes);
        $this->ensureRuntimeSupport();

        set_error_handler(
            static function (int $severity): never {
                throw new InvalidVerificationDocument('The document contains invalid image data.');
            },
            E_WARNING | E_NOTICE,
        );

        try {
            $mimeType = (new finfo(FILEINFO_MIME_TYPE))->buffer($contents);

            if (! is_string($mimeType) || ! isset(self::SUPPORTED_TYPES[$mimeType])) {
                throw new InvalidVerificationDocument('Only JPEG and PNG images are supported.');
            }

            $imageType = self::SUPPORTED_TYPES[$mimeType];

            $dimensions = getimagesizefromstring($contents);

            if ($dimensions === false || $dimensions[2] !== $imageType['image_type']) {
                throw new InvalidVerificationDocument(
                    'The document contains invalid image data.',
                );
            }

            $width = $dimensions[0];
            $height = $dimensions[1];

            $this->validateDimensions($width, $height);

            $this->validateDecodedImage(
                $contents,
                $width,
                $height,
            );

            return new ValidatedIdentityImage(
                mimeType: $mimeType,
                extension: $imageType['extension'],
                sizeBytes: $sizeBytes,
                width: $width,
                height: $height,
            );
        } finally {
            restore_error_handler();
        }
    }

    private function validateFileSize(int $sizeBytes): void
    {
        if ($sizeBytes === 0) {
            throw new InvalidVerificationDocument('The document must not be empty.');
        }

        if ($sizeBytes > self::MAX_FILE_SIZE_BYTES) {
            throw new InvalidVerificationDocument('The document exceeds the maximum allowed file size.');
        }
    }

    private function validateDimensions(int $width, int $height): void {
        if ($width < 1 || $height < 1 || $width > self::MAX_WIDTH || $height > self::MAX_HEIGHT || ($width * $height) > self::MAX_PIXELS) {
            throw new InvalidVerificationDocument('The document exceeds the allowed image dimensions.');
        }
    }

    private function validateDecodedImage(#[SensitiveParameter] string $contents, int $expectedWidth, int $expectedHeight): void {
        $image = imagecreatefromstring($contents);

        if (! $image instanceof GdImage) {
            throw new InvalidVerificationDocument('The document could not be decoded.');
        }

        if (imagesx($image) !== $expectedWidth || imagesy($image) !== $expectedHeight) {
            throw new InvalidVerificationDocument('The decoded image dimensions are invalid.');
        }
    }

    private function ensureRuntimeSupport(): void
    {
        if (! extension_loaded('fileinfo') || ! extension_loaded('gd')) {
            throw new LogicException('Required image processing extensions are unavailable.');
        }

        $support = gd_info();

        if (! ($support['JPEG Support'] ?? false) || ! ($support['PNG Support'] ?? false)) {
            throw new LogicException('Required image formats are unavailable.');
        }
    }
}
