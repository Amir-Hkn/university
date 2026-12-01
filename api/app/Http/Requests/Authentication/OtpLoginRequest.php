<?php

namespace App\Http\Requests\Authentication;

use Illuminate\Foundation\Http\FormRequest;

class OtpLoginRequest extends FormRequest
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
            'context_id' => [
                'bail',
                'required',
                'string',
                'uuid',
            ],
            'code' => [
                'bail',
                'required',
                'string',
                'size:'.config('otp.length'),
                'regex:/\A[0-9]+\z/',
            ],
            'user_id' => ['missing'],
            'purpose' => ['missing'],
            'role' => ['missing'],
            'role_id' => ['missing'],
            'status' => ['missing'],
            'permissions' => ['missing'],
        ];
    }
}
