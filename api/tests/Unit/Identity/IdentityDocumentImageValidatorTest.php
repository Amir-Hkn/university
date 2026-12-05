<?php

use App\Domain\Identity\DTOs\ValidatedIdentityImage;
use App\Domain\Identity\Validators\IdentityDocumentImageValidator;
use App\Exceptions\Identity\InvalidVerificationDocument;

beforeEach(function () {
    $this->validator = new IdentityDocumentImageValidator;

    $this->makeImage = function (
        string $format,
        int $width = 320,
        int $height = 240,
    ): string {
        $image = imagecreate($width, $height);

        imagecolorallocate($image, 255, 255, 255);

        ob_start();

        try {
            $written = match ($format) {
                'jpeg' => imagejpeg($image, null, 90),
                'png' => imagepng($image),
                'gif' => imagegif($image),
                default => throw new LogicException(
                    'Unsupported test image format.',
                ),
            };

            if (! $written) {
                throw new LogicException(
                    'Unable to generate the test image.',
                );
            }

            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    };
});

it('has the required image processing runtime support', function () {
    expect(extension_loaded('gd'))->toBeTrue()
        ->and(extension_loaded('fileinfo'))->toBeTrue();

    $support = gd_info();

    expect($support['JPEG Support'])->toBeTrue()
        ->and($support['PNG Support'])->toBeTrue();
});

it('validates supported image formats and returns metadata', function (
    string $format,
    string $expectedMimeType,
    string $expectedExtension,
) {
    $contents = ($this->makeImage)($format);

    $result = $this->validator->validate($contents);

    expect($result)
        ->toBeInstanceOf(ValidatedIdentityImage::class)
        ->and($result->mimeType)->toBe($expectedMimeType)
        ->and($result->extension)->toBe($expectedExtension)
        ->and($result->sizeBytes)->toBe(strlen($contents))
        ->and($result->width)->toBe(320)
        ->and($result->height)->toBe(240);
})->with([
    'jpeg' => [
        'jpeg',
        'image/jpeg',
        'jpg',
    ],
    'png' => [
        'png',
        'image/png',
        'png',
    ],
]);

it('rejects an empty document', function () {
    expect(
        fn () => $this->validator->validate('')
    )->toThrow(
        InvalidVerificationDocument::class,
        'The document must not be empty.',
    );
});

it('rejects unsupported non-image content', function (
    string $contents,
) {
    expect(
        fn () => $this->validator->validate($contents)
    )->toThrow(
        InvalidVerificationDocument::class,
    );
})->with([
    'plain text' => [
        'This is not an identity image.',
    ],
    'pdf' => [
        "%PDF-1.7\nSynthetic PDF content\n%%EOF",
    ],
    'svg' => [
        '<svg xmlns="http://www.w3.org/2000/svg"></svg>',
    ],
    'html' => [
        '<html><body>Invalid document</body></html>',
    ],
    'php source' => [
        '<?php echo "Invalid document";',
    ],
]);

it('rejects valid images in unsupported formats', function () {
    $contents = ($this->makeImage)('gif');

    expect(
        fn () => $this->validator->validate($contents)
    )->toThrow(
        InvalidVerificationDocument::class,
        'Only JPEG and PNG images are supported.',
    );
});

it('rejects documents exceeding the maximum file size', function () {
    $contents = str_repeat(
        'a',
        IdentityDocumentImageValidator::MAX_FILE_SIZE_BYTES + 1,
    );

    expect(
        fn () => $this->validator->validate($contents)
    )->toThrow(
        InvalidVerificationDocument::class,
        'The document exceeds the maximum allowed file size.',
    );
});

it('rejects images exceeding the allowed dimensions', function (
    int $width,
    int $height,
) {
    $contents = ($this->makeImage)(
        'png',
        $width,
        $height,
    );

    expect(
        fn () => $this->validator->validate($contents)
    )->toThrow(
        InvalidVerificationDocument::class,
        'The document exceeds the allowed image dimensions.',
    );
})->with([
    'excessive width' => [
        6001,
        100,
    ],
    'excessive height' => [
        100,
        6001,
    ],
    'excessive pixel count' => [
        4001,
        4000,
    ],
]);

it('accepts an image at the maximum width boundary', function () {
    $contents = ($this->makeImage)(
        'png',
        IdentityDocumentImageValidator::MAX_WIDTH,
        100,
    );

    $result = $this->validator->validate($contents);

    expect($result->width)->toBe(6000)
        ->and($result->height)->toBe(100);
});

it('rejects truncated image content', function () {
    $contents = ($this->makeImage)('png');

    $truncated = substr($contents, 0, 33);

    expect(
        fn () => $this->validator->validate($truncated)
    )->toThrow(
        InvalidVerificationDocument::class,
    );
});

it('restores the previous error handler after validation', function () {
    $previousHandler = static fn (): bool => true;

    set_error_handler($previousHandler);

    try {
        $contents = ($this->makeImage)('png');

        $this->validator->validate($contents);

        $probeHandler = static fn (): bool => true;

        $restoredHandler = set_error_handler(
            $probeHandler,
        );

        restore_error_handler();

        expect($restoredHandler)->toBe($previousHandler);
    } finally {
        restore_error_handler();
    }
});

it('restores the previous error handler after invalid image processing', function () {
    $previousHandler = static fn (): bool => true;

    set_error_handler($previousHandler);

    try {
        $contents = ($this->makeImage)('png');

        expect(
            fn () => $this->validator->validate(
                substr($contents, 0, 33),
            )
        )->toThrow(InvalidVerificationDocument::class);

        $probeHandler = static fn (): bool => true;

        $restoredHandler = set_error_handler(
            $probeHandler,
        );

        restore_error_handler();

        expect($restoredHandler)->toBe($previousHandler);
    } finally {
        restore_error_handler();
    }
});
