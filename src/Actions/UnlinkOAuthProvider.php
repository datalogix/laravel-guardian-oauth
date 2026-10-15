<?php

namespace Datalogix\GuardianOAuth\Actions;

use Datalogix\Guardian\Guardian;
use Datalogix\GuardianOAuth\Enums\OAuthAccountEvent;
use Datalogix\GuardianOAuth\Exceptions\OAuthException;
use Datalogix\GuardianOAuth\Exceptions\OAuthPasswordConfirmationException;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthIdentities;
use Datalogix\GuardianOAuth\Support\OAuth\ProviderName;
use Illuminate\Database\Eloquent\Model;

class UnlinkOAuthProvider
{
    public function __construct(
        protected OAuthIdentities $oauthIdentities,
    ) {}

    public function __invoke(Model $user, string $provider): bool
    {
        if (! Guardian::passwordWasRecentlyConfirmed()) {
            throw OAuthPasswordConfirmationException::requiredForChangingSignInMethods();
        }

        $fortress = Guardian::getCurrentOrDefaultFortress();
        $provider = OAuthPlugin::get()->normalizeOAuthProvider($provider);

        // Two requests unlinking the last two providers at once would each still see the other one.
        // The lock only holds inside a transaction of the connection of the user, even without databaseTransactions().
        $unlinked = $user->getConnection()->transaction(fn () => Guardian::wrapInDatabaseTransaction(function () use ($fortress, $user, $provider) {
            $user->newQuery()->lockForUpdate()->find($user->getKey());

            $linked = $this->oauthIdentities->linkedTo($fortress, $user);

            if (! array_key_exists($provider, $linked)) {
                return false;
            }

            // A user created by a provider has a password nobody knows: only a reset tells it. A provider
            // the fortress no longer offers doesn't sign anyone in.
            $usable = array_intersect_key($linked, array_flip(OAuthPlugin::for($fortress)->getOAuthProviders()));

            if (array_keys($usable) === [$provider] && ! $fortress->getForgotPasswordFeature()->hasFeature()) {
                throw OAuthException::lastSignInMethod();
            }

            return $this->oauthIdentities->unlink($fortress, $user, $provider);
        }));

        if (! $unlinked) {
            return false;
        }

        $fortress->recordAccountEvent($user, OAuthAccountEvent::OAuthUnlinked, [
            'provider' => ProviderName::of($provider),
        ]);

        return true;
    }
}
