<?php

namespace App\Http\Requests\Authentication;

final class TokenOtpLoginRequest extends OtpLoginRequest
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
