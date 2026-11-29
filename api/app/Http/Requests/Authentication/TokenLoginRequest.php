<?php

namespace App\Http\Requests\Authentication;

class TokenLoginRequest extends LoginRequest
{
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'device_name' => [
                'required',
                'string',
                'max:100',
            ],
        ]);
    }
}
