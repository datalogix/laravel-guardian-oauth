<?php

namespace Datalogix\GuardianOAuth\Exceptions;

use Datalogix\Guardian\Exceptions\Concerns\HasRateLimitedMessage;
use Illuminate\Validation\ValidationException;

class OAuthException extends ValidationException
{
    use HasRateLimitedMessage;

    /**
     * Above the form, like the others: completing the registration may not ask for the identifier.
     */
    public static function rateLimited(int $seconds): static
    {
        return static::withRateLimitedMessage('oauth', $seconds);
    }

    public static function providerNotEnabled(): static
    {
        return static::withMessages([
            'oauth' => [__('The provider is not enabled.')],
        ]);
    }

    public static function unableToAuthenticate(): static
    {
        return static::withMessages([
            'oauth' => [__('Unable to authenticate with the provider.')],
        ]);
    }

    public static function noAccountFound(): static
    {
        return static::withMessages([
            'oauth' => [__('No account was found for this provider.')],
        ]);
    }

    public static function cannotAccess(): static
    {
        return static::withMessages([
            'oauth' => [__('auth.failed')],
        ]);
    }

    public static function emailAlreadyExists(): static
    {
        return static::withMessages([
            'oauth' => [__('An account already exists for this e-mail.')],
        ]);
    }

    public static function emailNotVerified(): static
    {
        return static::withMessages([
            'oauth' => [__('The provider did not confirm that this e-mail is verified, so no account was created.')],
        ]);
    }

    public static function manualLinkRequired(): static
    {
        return static::withMessages([
            'oauth' => [__('Manual account linking is required for this e-mail.')],
        ]);
    }

    public static function unableToRedirect(): static
    {
        return static::withMessages([
            'oauth' => [__('Unable to redirect to the provider.')],
        ]);
    }

    public static function providerNotConfigured(): static
    {
        return static::withMessages([
            'oauth' => [__('This provider is not available right now.')],
        ]);
    }

    public static function identityAlreadyLinked(): static
    {
        return static::withMessages([
            'oauth' => [__('This account is already linked to another user.')],
        ]);
    }

    public static function registrationNotPending(): static
    {
        return static::withMessages([
            'oauth' => [__('There is no pending registration to complete. Please log in again.')],
        ]);
    }

    public static function returnNotPending(): static
    {
        return static::withMessages([
            'oauth' => [__('The provider sent you back unexpectedly. Please try again.')],
        ]);
    }

    public static function notLinked(): static
    {
        return static::withMessages([
            'oauth' => [__('This account of the provider is not linked to yours.')],
        ]);
    }

    public static function notAllowed(): static
    {
        return static::withMessages([
            'oauth' => [__('This account of the provider cannot be used here.')],
        ]);
    }

    public static function lastLoginMethod(): static
    {
        return static::withMessages([
            'oauth' => [__('This is the only way to log in to your account, so it cannot be removed.')],
        ]);
    }
}
