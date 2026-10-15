<?php

namespace Datalogix\GuardianOAuth\Actions\Concerns;

use Datalogix\Guardian\Guardian;
use Datalogix\GuardianOAuth\Exceptions\OAuthException;
use Datalogix\GuardianOAuth\Exceptions\OAuthProviderNotConfiguredException;
use Datalogix\GuardianOAuth\OAuthPlugin;

trait ResolvesOAuthProvider
{
    protected function resolveEnabledOAuthProvider(string $provider): string
    {
        $provider = OAuthPlugin::get()->normalizeOAuthProvider($provider);

        if (! OAuthPlugin::get()->hasOAuthProvider($provider)) {
            throw OAuthException::providerNotEnabled();
        }

        $hasId = config("services.{$provider}.client_id") || config("services.{$provider}.key");
        $hasSecret = config("services.{$provider}.client_secret") || config("services.{$provider}.secret");

        if (! $hasId || ! $hasSecret) {
            report(OAuthProviderNotConfiguredException::make(Guardian::getCurrentOrDefaultFortress()->getId(), $provider));

            throw OAuthException::providerNotConfigured();
        }

        return $provider;
    }
}
