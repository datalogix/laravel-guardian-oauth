<?php

namespace Datalogix\GuardianOAuth\Actions\Concerns;

use Datalogix\Guardian\Guardian;
use Datalogix\GuardianOAuth\Exceptions\OAuthConfigurationException;
use Datalogix\GuardianOAuth\Exceptions\OAuthException;
use Datalogix\GuardianOAuth\OAuthPlugin;

trait ResolvesOAuthProvider
{
    protected function resolveEnabledOAuthProvider(string $provider): string
    {
        $provider = OAuthPlugin::get()->normalizeOAuthProvider($provider);

        if (! OAuthPlugin::get()->hasOAuthProvider($provider)) {
            throw OAuthException::providerNotEnabled();
        }

        if (! OAuthPlugin::get()->isOAuthProviderConfigured($provider)) {
            $config = OAuthPlugin::get()->getOAuthProviderOptions($provider)['config'];

            report(OAuthConfigurationException::providerNotConfigured(Guardian::getCurrentOrDefaultFortress()->getId(), $provider, is_string($config) ? $config : null));

            throw OAuthException::providerNotConfigured();
        }

        return $provider;
    }
}
