<?php

use App\Domain\Identity\Services\IdentityDocumentImageNormalizer;
use App\Domain\Identity\Validators\IdentityDocumentImageValidator;
use App\Exceptions\Identity\InvalidVerificationDocument;

beforeEach(function () {
    $this->normalizer = new IdentityDocumentImageNormalizer(
        new IdentityDocumentImageValidator,
    );

    $this->makeJpeg = function (
        int $orientation = 1,
    ): string {
        $image = imagecreatetruecolor(80, 40);

        $red = imagecolorallocate($image, 255, 0, 0);
        $green = imagecolorallocate($image, 0, 255, 0);
        $blue = imagecolorallocate($image, 0, 0, 255);
        $yellow = imagecolorallocate($image, 255, 255, 0);

        imagefilledrectangle($image, 0, 0, 39, 19, $red);
        imagefilledrectangle($image, 40, 0, 79, 19, $green);
        imagefilledrectangle($image, 0, 20, 39, 39, $blue);
        imagefilledrectangle($image, 40, 20, 79, 39, $yellow);

        ob_start();

        try {
            imagejpeg($image, null, 100);

            $jpeg = (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }

        // Synthetic EXIF APP1 segment with an orientation tag.
        $tiff = 'II'
            .pack('vV', 42, 8)
            .pack('v', 1)
            .pack('vvV', 0x0112, 3, 1)
            .pack('v', $orientation)
            ."\x00\x00"
            .pack('V', 0);

        $payload = "Exif\x00\x00".$tiff;

        $app1 = "\xff\xe1"
            .pack('n', strlen($payload) + 2)
            .$payload;

        return substr($jpeg, 0, 2)
            .$app1
            .substr($jpeg, 2);
    };
});

it('has the required exif runtime support', function () {
    expect(extension_loaded('exif'))->toBeTrue();
});

it('normalizes all jpeg orientation values', function (
    int $orientation,
    int $width,
    int $height,
    array $expectedColors,
) {
    $source = ($this->makeJpeg)($orientation);

    $result = $this->normalizer->normalize($source);

    expect($result->metadata->width)->toBe($width)
        ->and($result->metadata->height)->toBe($height)
        ->and($result->metadata->mimeType)->toBe('image/jpeg')
        ->and($result->metadata->sizeBytes)
        ->toBe(strlen($result->contents()));

    $decoded = imagecreatefromstring(
        $result->contents(),
    );

    $positions = [
        [5, 5],
        [$width - 6, 5],
        [5, $height - 6],
        [$width - 6, $height - 6],
    ];

    $colors = [
        'red' => [255, 0, 0],
        'green' => [0, 255, 0],
        'blue' => [0, 0, 255],
        'yellow' => [255, 255, 0],
    ];

    foreach ($positions as $index => [$x, $y]) {
        $actual = imagecolorsforindex(
            $decoded,
            imagecolorat($decoded, $x, $y),
        );

        $expected = $colors[$expectedColors[$index]];

        expect(abs($actual['red'] - $expected[0]))
            ->toBeLessThan(30);

        expect(abs($actual['green'] - $expected[1]))
            ->toBeLessThan(30);

        expect(abs($actual['blue'] - $expected[2]))
            ->toBeLessThan(30);
    }
})->with([
    'normal' => [
        1, 80, 40,
        ['red', 'green', 'blue', 'yellow'],
    ],
    'horizontal mirror' => [
        2, 80, 40,
        ['green', 'red', 'yellow', 'blue'],
    ],
    'rotate 180' => [
        3, 80, 40,
        ['yellow', 'blue', 'green', 'red'],
    ],
    'vertical mirror' => [
        4, 80, 40,
        ['blue', 'yellow', 'red', 'green'],
    ],
    'transpose' => [
        5, 40, 80,
        ['red', 'blue', 'green', 'yellow'],
    ],
    'rotate clockwise' => [
        6, 40, 80,
        ['blue', 'red', 'yellow', 'green'],
    ],
    'transverse' => [
        7, 40, 80,
        ['yellow', 'green', 'blue', 'red'],
    ],
    'rotate counterclockwise' => [
        8, 40, 80,
        ['green', 'yellow', 'red', 'blue'],
    ],
]);

it('removes original jpeg metadata and comments', function () {
    $source = ($this->makeJpeg)(6);

    $comment = 'Synthetic identity metadata marker';

    $commentSegment = "\xff\xfe"
        .pack('n', strlen($comment) + 2)
        .$comment;

    $source = substr($source, 0, 2)
        .$commentSegment
        .substr($source, 2);

    $result = $this->normalizer->normalize($source);

    expect($result->contents())
        ->not->toContain($comment)
        ->not->toContain("Exif\x00\x00");
});

it('preserves png transparency and dimensions', function () {
    $image = imagecreatetruecolor(32, 24);

    imagealphablending($image, false);
    imagesavealpha($image, true);

    $transparent = imagecolorallocatealpha(
        $image,
        255,
        0,
        0,
        127,
    );

    imagefill($image, 0, 0, $transparent);

    ob_start();

    try {
        imagepng($image);

        $source = (string) ob_get_contents();
    } finally {
        ob_end_clean();
    }

    $result = $this->normalizer->normalize($source);

    expect($result->metadata->mimeType)->toBe('image/png')
        ->and($result->metadata->width)->toBe(32)
        ->and($result->metadata->height)->toBe(24);

    $decoded = imagecreatefromstring(
        $result->contents(),
    );

    $pixel = imagecolorsforindex(
        $decoded,
        imagecolorat($decoded, 0, 0),
    );

    expect($pixel['alpha'])->toBe(127);
});

it('rejects invalid images before normalization', function () {
    expect(
        fn () => $this->normalizer->normalize(
            'Invalid image data.',
        )
    )->toThrow(InvalidVerificationDocument::class);
});

it('prevents serialization of normalized image contents', function () {
    $result = $this->normalizer->normalize(
        ($this->makeJpeg)(),
    );

    expect(
        fn () => serialize($result)
    )->toThrow(LogicException::class);

    expect($result->__debugInfo()['contents'])
        ->toBe('[REDACTED]');
});
