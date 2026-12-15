<?php

namespace Datalogix\GuardianOAuth\Tests\Fixtures;

use Datalogix\Guardian\Contracts\IdentifierType;
use Illuminate\Support\Str;

/**
 * Identifiers that can be made up, with rules and a normalization of their own.
 */
enum StrictIdentifier: string implements IdentifierType
{
    // Too short for any identifier the plugin makes up.
    case Handle = 'handle';

    // Kept in upper case.
    case Code = 'code';

    public function label(): string
    {
        return Str::headline($this->value);
    }

    public function normalize(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        return $this === self::Code ? Str::upper(trim($value)) : Str::lower(trim($value));
    }

    public function rules(): array
    {
        return match ($this) {
            self::Handle => ['required', 'string', 'alpha_num', 'max:8'],
            self::Code => ['required', 'string', 'uppercase', 'max:20'],
        };
    }

    public function canBeGenerated(): bool
    {
        return true;
    }

    public function field(): array
    {
        return [
            'type' => 'text',
            'inputmode' => 'text',
            'autocomplete' => 'username',
            'placeholder' => null,
            'mask' => null,
        ];
    }

    public function forgotPasswordDescription(): string
    {
        return "Enter your {$this->value} and we'll send you a password reset link.";
    }
}
