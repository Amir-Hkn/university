<?php

namespace App\Http\Requests\Authentication;

use App\Authentication\Data\LoginCredentials;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'identifier' => [
                'required',
                'string',
                'max:254',
            ],

            'password' => [
                'required',
                'string',
                'max:1024',
            ],
        ];
    }

    public function credentials(): LoginCredentials
    {
        $validated = $this->validated();

        try {
            return LoginCredentials::from(
                $validated['identifier'],
                $validated['password'],
            );
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages([
                'identifier' => [
                    'The login identifier is invalid.',
                ],
            ]);
        }
    }
}
