<?php

namespace App\Http\Requests\Identity;

use App\Domain\Identity\Validators\IdentityDocumentImageValidator;
use App\Models\IdentityVerificationCase;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class UploadVerificationDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::forUser($this->user())->allows(
            'create',
            IdentityVerificationCase::class,
        );
    }

    public function validationData(): array
    {
        $contentType = (string) $this->header(
            'Content-Type',
            '',
        );

        abort_unless(preg_match('~\Amultipart/form-data(?:\s*;|\z)~i', $contentType,) === 1, 415);

        if ($this->query->all() !== [] || $this->request->all() !== [] || array_diff(array_keys($this->allFiles()), ['document'],) !== []) {
            throw ValidationException::withMessages([
                'data' => [
                    'The request contains unsupported fields.',
                ],
            ]);
        }

        return [
            'document' => $this->file('document'),
        ];
    }

    public function rules(): array
    {
        $maximumKilobytes = intdiv(IdentityDocumentImageValidator::MAX_FILE_SIZE_BYTES, 1024);

        return [
            'document' => [
                'bail',
                'required',
                'file',
                'min:1',
                'max:'.$maximumKilobytes,
            ],
        ];
    }

    public function documentContents(): string
    {
        $file = $this->validated('document');

        if (! $file instanceof UploadedFile || ! $file->isValid()) {
            throw ValidationException::withMessages([
                'document' => [
                    'The uploaded document is invalid.',
                ],
            ]);
        }

        $maximumSize = IdentityDocumentImageValidator::MAX_FILE_SIZE_BYTES;

        $size = $file->getSize();

        if (! is_int($size) || $size < 1 || $size > $maximumSize) {
            throw ValidationException::withMessages([
                'document' => [
                    'The uploaded document size is invalid.',
                ],
            ]);
        }

        $path = $file->getRealPath();

        if ($path === false) {
            throw new RuntimeException('Unable to access the uploaded document.');
        }

        $stream = fopen($path, 'rb');

        if ($stream === false) {
            throw new RuntimeException('Unable to open the uploaded document.');
        }

        try {
            $contents = stream_get_contents($stream, $maximumSize + 1);

            if (! is_string($contents) || strlen($contents) !== $size || strlen($contents) > $maximumSize) {
                throw new RuntimeException('Unable to read the uploaded document.');
            }

            return $contents;
        } finally {
            fclose($stream);
        }
    }
}
