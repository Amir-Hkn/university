<?php

namespace App\Http\Requests\Registration;

use Illuminate\Foundation\Http\FormRequest;

final class StudentRegistrationRequest extends FormRequest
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
            'role' => ['missing'],
            'role_id' => ['missing'],
            'status' => ['missing'],
            'user_id' => ['missing'],
            'purpose' => ['missing'],
            'permissions' => ['missing'],
            'mobile_verified_at' => ['missing'],
            'email_verified_at' => ['missing'],
            'identity_verified_at' => ['missing'],
            'identity_verification_status' => ['missing'],
        ];
    }
}
