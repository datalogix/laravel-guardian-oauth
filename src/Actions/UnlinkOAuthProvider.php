<?php

namespace Datalogix\GuardianOAuth\Actions;

use Datalogix\Guardian\Actions\Concerns\HasRateLimiter;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Database\UserAttributes;
use Datalogix\GuardianOAuth\Enums\OAuthAccountEvent;
use Datalogix\GuardianOAuth\Exceptions\OAuthException;
use Datalogix\GuardianOAuth\Exceptions\OAuthPasswordConfirmationException;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthIdentities;
use Illuminate\Database\Eloquent\Model;

class UnlinkOAuthProvider
{
    use HasRateLimiter;

    public function __construct(
        protected OAuthIdentities $oauthIdentities,
    ) {}

    /**
     * Limited here, by the limit of the page: its endpoints, of every front-end, aren't throttled.
     */
    public function __invoke(Model $user, string $provider): bool
    {
        return $this->throttleAction(
            fn (): bool => $this->unlink($user, $provider),
            fn (int $seconds): never => throw OAuthException::rateLimited($seconds),
            UserAttributes::keyOf($user),
            OAuthPlugin::get()->getOAuthConnectionsFeature()->getMaxAttempts(),
        );
    }

    protected function unlink(Model $user, string $provider): bool
    {
        if (! Guardian::passwordWasRecentlyConfirmed()) {
            throw OAuthPasswordConfirmationException::requiredForChangingLoginMethods();
        }

        $fortress = Guardian::getCurrentOrDefaultFortress();
        $provider = OAuthPlugin::get()->normalizeOAuthProvider($provider);

        // Two requests unlinking the last two providers at once would each still see the other one.
        // The lock only holds inside a transaction of the connection of the user, even without databaseTransactions().
        $unlinked = $user->getConnection()->transaction(fn (): mixed => Guardian::wrapInDatabaseTransaction(function () use ($fortress, $user, $provider): bool {
            $user->newQuery()->lockForUpdate()->find($user->getKey());

            $linked = $this->oauthIdentities->linkedTo($fortress, $user);

            if (! array_key_exists($provider, $linked)) {
                return false;
            }

            // Another provider still logs in, or a way of the fortress besides the providers, like the password.
            // A provider the fortress no longer offers doesn't log anyone in.
            $offered = array_intersect(array_keys($linked), OAuthPlugin::for($fortress)->getOAuthProviders());

            if (array_values($offered) === [$provider] && ! $fortress->canLoginWithout($user, 'oauth')) {
                throw OAuthException::lastLoginMethod();
            }

            return $this->oauthIdentities->unlink($fortress, $user, $provider);
        }));

        if (! $unlinked) {
            return false;
        }

        $fortress->recordAccountEvent($user, OAuthAccountEvent::OAuthUnlinked, [
            'provider' => OAuthPlugin::for($fortress)->getOAuthProviderLabel($provider),
        ]);

        return true;
    }
}
