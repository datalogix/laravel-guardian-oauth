<?php

namespace Datalogix\GuardianOAuth\Actions;

use Datalogix\Guardian\Guardian;
use Datalogix\GuardianOAuth\Actions\Concerns\ResolvesOAuthProvider;
use Datalogix\GuardianOAuth\Exceptions\OAuthException;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthIdentities;
use Datalogix\GuardianOAuth\Support\OAuth\SocialiteDriverResolver;
use Illuminate\Database\Eloquent\Model;
use Throwable;

class ConfirmPasswordWithOAuth
{
    use ResolvesOAuthProvider;

    public function __construct(
        protected OAuthIdentities $oauthIdentities,
        protected SocialiteDriverResolver $driverResolver,
    ) {}

    public function __invoke(Model $user, string $provider): void
    {
        $provider = $this->resolveEnabledOAuthProvider($provider);
        $pending = OAuthPlugin::get()->pullPendingOAuthReturn('confirm');

        if (! $pending || $pending['provider'] !== $provider || (string) $pending['user_id'] !== (string) $user->getAuthIdentifier()) {
            throw OAuthException::returnNotPending();
        }

        try {
            $providerUserId = (string) $this->driverResolver->resolve($provider, OAuthPlugin::get()->getOAuthFeature()->getCallbackUrl($provider))->user()->getId();
        } catch (Throwable $exception) {
            report($exception);

            throw OAuthException::unableToAuthenticate();
        }

        // The account of the provider must be the one linked to this user, not any account the person has there.
        $linkedId = $providerUserId === '' ? null : $this->oauthIdentities->findAuthenticatableId(
            Guardian::getCurrentOrDefaultFortress(),
            $provider,
            $providerUserId,
            $user::class,
        );

        if ((string) $linkedId !== (string) $user->getAuthIdentifier()) {
            throw OAuthException::notLinked();
        }

        Guardian::markPasswordConfirmed(via: 'oauth');
    }
}
