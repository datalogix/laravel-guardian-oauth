<?php

namespace Datalogix\GuardianOAuth\Exceptions;

use Datalogix\Guardian\Exceptions\ConfigurationException;
use Datalogix\GuardianOAuth\Enums\OAuthEmailCollisionPolicy;

class OAuthConfigurationException extends ConfigurationException
{
    public static function connectionsNeedGuardianController(string $fortressId, string $controller): self
    {
        return new self(
            "The fortress [{$fortressId}] turns on the OAuth connections page (oauthConnections: true), but its OAuth callback is handled by [{$controller}]. ".
            'Linking a provider comes back through that callback, which only Guardian\'s OAuthController handles: '.
            'extend it, or turn the page off (oauthConnections: false).'
        );
    }

    public static function manualLinkNeedsConnections(string $fortressId): self
    {
        return new self(
            "The fortress [{$fortressId}] asks users to link a provider themselves (emailCollisionPolicy: require_manual_link), but has no page to link it: ".
            'turn it on (oauthConnections: true), or choose another policy.'
        );
    }

    public static function unknownEmailCollisionPolicy(string $fortressId, string $policy): self
    {
        $policies = implode(', ', array_column(OAuthEmailCollisionPolicy::cases(), 'value'));

        return new self("The fortress [{$fortressId}] asks for the e-mail collision policy [{$policy}], which is not one of: {$policies}.");
    }

    /**
     * @param  ?string  $config  The key of its config, or null when the config is an array given with the provider.
     */
    public static function providerNotConfigured(string $fortressId, string $provider, ?string $config = null): self
    {
        $where = $config === null ? 'the config array given with it' : "config('{$config}')";

        return new self(
            "The fortress [{$fortressId}] enables the OAuth provider [{$provider}], but {$where} lacks its credentials: ".
            'it needs client_id (or key), and client_secret (or secret, or private_key for drivers like Apple\'s that make the secret with it).'
        );
    }
}
