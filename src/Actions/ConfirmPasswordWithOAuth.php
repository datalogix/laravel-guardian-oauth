<?php

namespace Datalogix\GuardianOAuth\Actions;

use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Database\UserAttributes;
use Datalogix\GuardianOAuth\Actions\Concerns\CallsOAuthProvider;
use Datalogix\GuardianOAuth\Actions\Concerns\ResolvesOAuthProvider;
use Datalogix\GuardianOAuth\Exceptions\OAuthException;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthIdentities;
use Datalogix\GuardianOAuth\Support\OAuth\SocialiteDriverResolver;
use Illuminate\Database\Eloquent\Model;

class ConfirmPasswordWithOAuth
{
    use CallsOAuthProvider;
    use ResolvesOAuthProvider;

    public function __construct(
        protected OAuthIdentities $oauthIdentities,
        protected SocialiteDriverResolver $driverResolver,
    ) {}

    public function __invoke(Model $user, string $provider): void
    {
        $provider = $this->resolveEnabledOAuthProvider($provider);
        $pending = OAuthPlugin::get()->pullPendingOAuthReturn('confirm');

        if (! $pending || $pending['provider'] !== $provider || (string) $pending['user_id'] !== UserAttributes::keyOf($user)) {
            throw OAuthException::returnNotPending();
        }

        $providerUserId = (string) $this->retrieveOAuthUser($provider)->getId();

        // The account of the provider must be the one linked to this user, not any account the person has there.
        $linkedId = $providerUserId === '' ? null : $this->oauthIdentities->findAuthenticatableId(
            Guardian::getCurrentOrDefaultFortress(),
            $provider,
            $providerUserId,
            $user::class,
        );

        if ((string) $linkedId !== UserAttributes::keyOf($user)) {
            throw OAuthException::notLinked();
        }

        Guardian::markPasswordConfirmed(method: 'oauth');
    }
}
