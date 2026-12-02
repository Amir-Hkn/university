<?php

use App\Domain\Identity\Validators\NationalIdValidator;

it('accepts structurally valid national ids', function (string $nationalId) {
    $validator = new NationalIdValidator;

    expect($validator->isValid($nationalId))->toBeTrue();
})->with([
    'remainder greater than one' => ['0000000019'],
    'remainder equal to one' => ['0000000061'],
    'remainder equal to zero' => ['0000000140'],
]);

it('rejects invalid national ids', function (mixed $nationalId) {
    $validator = new NationalIdValidator;

    expect($validator->isValid($nationalId))->toBeFalse();
})->with([
    'invalid checksum' => ['0000000018'],
    'too short' => ['123456789'],
    'too long' => ['12345678901'],
    'all zeros' => ['0000000000'],
    'repeated digits' => ['1111111111'],
    'contains letters' => ['123456789A'],
    'contains spaces' => ['12345 7890'],
    'leading whitespace' => [' 0000000019'],
    'trailing whitespace' => ['0000000019 '],
    'trailing newline' => ["0000000019\n"],
    'persian digits' => ['۰۰۰۰۰۰۰۰۱۹'],
    'arabic digits' => ['٠٠٠٠٠٠٠٠١٩'],
    'empty string' => [''],
    'integer' => [1234567891],
    'float' => [1234567891.0],
    'boolean' => [true],
    'null' => [null],
    'array' => [['0000000019']],
]);
