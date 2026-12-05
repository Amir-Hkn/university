<?php

namespace App\Domain\Identity\Services;

use App\Domain\Identity\DTOs\NormalizedIdentityImage;
use App\Domain\Identity\Validators\IdentityDocumentImageValidator;
use App\Exceptions\Identity\InvalidVerificationDocument;
use GdImage;
use LogicException;
use SensitiveParameter;

final class IdentityDocumentImageNormalizer
{
    public function __construct(private readonly IdentityDocumentImageValidator $validator) {}

    public function normalize(#[SensitiveParameter] string $contents): NormalizedIdentityImage {
        $metadata = $this->validator->validate($contents);

        set_error_handler(
            static function (): never {
                throw new InvalidVerificationDocument('Unable to process the document image.');
            },
            E_WARNING | E_NOTICE,
        );

        try {
            $orientation = $metadata->mimeType === 'image/jpeg' ? $this->readJpegOrientation($contents) : 1;

            $image = imagecreatefromstring($contents);

            if (! $image instanceof GdImage) {
                throw new InvalidVerificationDocument('Unable to decode the document image.');
            }

            $image = $this->normalizeOrientation(
                $image,
                $orientation,
            );

            if ($metadata->mimeType === 'image/png') {
                imagealphablending($image, false);
                imagesavealpha($image, true);
            }

            $normalizedContents = $this->encode(
                $image,
                $metadata->mimeType,
            );

            unset($image);
        } finally {
            restore_error_handler();
        }

        $normalizedMetadata = $this->validator->validate(
            $normalizedContents,
        );

        return new NormalizedIdentityImage(
            metadata: $normalizedMetadata,
            contents: $normalizedContents,
        );
    }

    private function readJpegOrientation(#[SensitiveParameter] string $contents): int {
        if (! extension_loaded('exif')) {
            throw new LogicException('The EXIF extension is unavailable.');
        }

        $stream = fopen('php://memory', 'w+b');

        if ($stream === false) {
            throw new LogicException('Unable to open the image processing stream.');
        }

        try {
            if (fwrite($stream, $contents) !== strlen($contents) || ! rewind($stream)) {
                throw new LogicException('Unable to prepare the image processing stream.');
            }

            $exif = exif_read_data($stream);

            if ($exif === false) {
                throw new InvalidVerificationDocument('Unable to read JPEG image metadata.');
            }

            $orientation = $exif['Orientation'] ?? 1;

            if (! is_int($orientation) || $orientation < 1 || $orientation > 8) {
                throw new InvalidVerificationDocument('The document image orientation is invalid.');
            }

            return $orientation;
        } finally {
            fclose($stream);
        }
    }

    private function normalizeOrientation(GdImage $image, int $orientation): GdImage {
        if (in_array($orientation, [2, 5, 7], true)) {
            if (! imageflip($image, IMG_FLIP_HORIZONTAL)) {
                throw new InvalidVerificationDocument('Unable to normalize the image orientation.');
            }
        }

        if ($orientation === 4) {
            if (! imageflip($image, IMG_FLIP_VERTICAL)) {
                throw new InvalidVerificationDocument('Unable to normalize the image orientation.');
            }
        }

        $angle = match ($orientation) {
            3 => 180,
            5, 8 => 90,
            6, 7 => -90,
            default => 0,
        };

        if ($angle === 0) {
            return $image;
        }

        $rotatedImage = imagerotate(
            $image,
            $angle,
            0,
        );

        if (! $rotatedImage instanceof GdImage) {
            throw new InvalidVerificationDocument('Unable to rotate the document image.');
        }

        return $rotatedImage;
    }

    private function encode(GdImage $image, string $mimeType): string {
        ob_start();

        try {
            $encoded = match ($mimeType) {
                'image/jpeg' => imagejpeg(
                    $image,
                    null,
                    95,
                ),
                'image/png' => imagepng(
                    $image,
                    null,
                    6,
                ),
                default => throw new LogicException('Unsupported image encoding format.'),
            };

            $contents = ob_get_contents();

            if (! $encoded || ! is_string($contents) || $contents === '') {
                throw new InvalidVerificationDocument('Unable to encode the document image.');
            }

            return $contents;
        } finally {
            ob_end_clean();
        }
    }
}
