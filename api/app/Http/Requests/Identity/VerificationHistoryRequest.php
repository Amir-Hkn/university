<?php

namespace App\Http\Requests\Identity;

use App\Models\IdentityVerificationCase;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class VerificationHistoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::forUser($this->user())->allows(
            'viewAny',
            IdentityVerificationCase::class,
        );
    }

    public function rules(): array
    {
        return [
            'page' => [
                'sometimes',
                'required',
                'integer',
                'min:1',
                'max:10000',
            ],
        ];
    }

    public function validationData(): array
    {
        return $this->query->all();
    }
}
