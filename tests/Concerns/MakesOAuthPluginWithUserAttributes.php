<?php

namespace Datalogix\GuardianOAuth\Tests\Concerns;

use Datalogix\GuardianOAuth\OAuthPlugin;

trait MakesOAuthPluginWithUserAttributes
{
    /**
     * Attributes of the user made by the provider, some of which logging in relies on and must not be changed.
     * Public, as the defineEnvironment() of a Pest file calls it without the scope of the class.
     */
    public function pluginWithUserAttributes(): OAuthPlugin
    {
        return OAuthPlugin::make(
            providers: ['github'],
            createUserIfMissing: true,
            userAttributesUsing: fn ($oauthUser, array $raw, string $provider) => [
                'name' => $raw['given_name'].' '.$raw['family_name'],
                'username' => "{$provider}-{$oauthUser->getNickname()}",
                'email' => 'someone-else@example.com',
                'password' => 'known',
                'email_verified_at' => null,
            ],
        );
    }
}
