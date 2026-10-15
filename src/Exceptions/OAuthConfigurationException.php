<?php

namespace Datalogix\GuardianOAuth\Exceptions;

use Datalogix\Guardian\Exceptions\GuardianException;
use Datalogix\GuardianOAuth\Enums\OAuthEmailCollisionPolicy;

class OAuthConfigurationException extends GuardianException
{
    public static function connectionsNeedGuardianController(string $fortressId, string $controller): static
    {
        return new static(
            "The Fortress [{$fortressId}] enables oauthConnections(), but its OAuth callback is handled by [{$controller}]. ".
            'Linking a provider comes back through that callback, which only Guardian\'s OAuthController handles: '.
            'extend it, or remove oauthConnections().'
        );
    }

    public static function socialiteNotInstalled(string $fortressId): static
    {
        return new static(
            "The Fortress [{$fortressId}] enables the OAuth feature, but Laravel Socialite is not installed. ".
            'Run [composer require laravel/socialite] to use OAuth / social login.'
        );
    }

    public static function unknownEmailCollisionPolicy(string $fortressId, string $policy): static
    {
        $policies = implode(', ', array_column(OAuthEmailCollisionPolicy::cases(), 'value'));

        return new static("The Fortress [{$fortressId}] asks for the e-mail collision policy [{$policy}], which is not one of: {$policies}.");
    }
}
