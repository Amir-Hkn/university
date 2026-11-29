<?php

namespace App\Authentication\Data;

use InvalidArgumentException;
use SensitiveParameter;

final readonly class LoginCredentials
{
    private function __construct(
        public string $identifier,
        public string $field,
        #[SensitiveParameter]
        private string $password,
    ) {}

    public static function from(string $identifier, #[SensitiveParameter] string $password,): self
    {
        $identifier = trim($identifier);

        if ($password === '') {
            throw new InvalidArgumentException('Password is required.');
        }

        if (filter_var($identifier, FILTER_VALIDATE_EMAIL)) {
            return new self(
                identifier: strtolower($identifier),
                field: 'email',
                password: $password,
            );
        }

        if (preg_match('/^\+[1-9][0-9]{1,14}$/D', $identifier) === 1) {
            return new self(
                identifier: $identifier,
                field: 'mobile',
                password: $password,
            );
        }

        throw new InvalidArgumentException('Invalid login identifier.');
    }

    public function password(): string
    {
        return $this->password;
    }
}
