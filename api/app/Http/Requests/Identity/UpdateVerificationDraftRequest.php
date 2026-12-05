<?php

namespace App\Http\Requests\Identity;

final class UpdateVerificationDraftRequest extends VerificationWriteRequest
{
    protected function allowedFields(): array
    {
        return [
            'national_id',
            'birth_date',
            'requested_program_id',
        ];
    }

    public function rules(): array
    {
        return [
            'national_id' => [
                'sometimes',
                'required',
                'string',
                'size:10',
            ],
            'birth_date' => [
                'sometimes',
                'required',
                'string',
                'size:10',
            ],
            'requested_program_id' => [
                'sometimes',
                'required',
                'integer',
                'min:1',
            ],
        ];
    }
}
