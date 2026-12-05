<?php

namespace App\Http\Requests\Identity;

use App\Models\IdentityVerificationCase;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use JsonException;
use stdClass;

abstract class VerificationWriteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::forUser($this->user())->allows('create', IdentityVerificationCase::class);
    }

    abstract protected function allowedFields(): array;

    public function validationData(): array
    {
        abort_unless(
            $this->isJson(),
            415,
            'Unsupported media type.',
        );

        if ($this->query->all() !== []) {
            throw ValidationException::withMessages([
                'data' => [
                    'Query parameters are not allowed for this operation.',
                ],
            ]);
        }

        try {
            $decoded = json_decode(
                $this->getContent(),
                false,
                512,
                JSON_THROW_ON_ERROR,
            );
        } catch (JsonException) {
            throw ValidationException::withMessages([
                'data' => ['Invalid JSON payload.'],
            ]);
        }

        if (! $decoded instanceof stdClass) {
            throw ValidationException::withMessages([
                'data' => ['The payload must be a JSON object.'],
            ]);
        }

        $data = (array) $decoded;

        if (array_diff(array_keys($data), $this->allowedFields()) !== []) {
            throw ValidationException::withMessages([
                'data' => [
                    'The payload contains unsupported fields.',
                ],
            ]);
        }

        return $data;
    }
}
