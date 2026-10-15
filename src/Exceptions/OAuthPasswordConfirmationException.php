<?php

namespace Datalogix\GuardianOAuth\Exceptions;

use Datalogix\Guardian\Exceptions\PasswordConfirmationException;

class OAuthPasswordConfirmationException extends PasswordConfirmationException
{
    public static function requiredForChangingSignInMethods(): static
    {
        return static::withMessages([
            'password' => [__('Please confirm your password before changing how you sign in.')],
        ]);
    }
}
