<?php

namespace App\Http\Requests\Identity;

final class CreateVerificationDraftRequest extends VerificationWriteRequest
{
    protected function allowedFields(): array
    {
        return [];
    }

    public function rules(): array
    {
        return [];
    }
}
