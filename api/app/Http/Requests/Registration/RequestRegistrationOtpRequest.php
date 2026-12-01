<?php

namespace App\Http\Requests\Registration;

use Illuminate\Foundation\Http\FormRequest;

final class RequestRegistrationOtpRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'mobile' => [
                'bail',
                'required',
                'string',
                'max:16',
                'regex:/\A\+[1-9][0-9]{1,14}\z/',
            ],
            'purpose' => ['missing'],
            'user_id' => ['missing'],
            'role' => ['missing'],
            'role_id' => ['missing']
        ];
    }
}
