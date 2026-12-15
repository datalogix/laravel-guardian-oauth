<?php

namespace Datalogix\GuardianOAuth\Actions;

use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Database\UserAttributes;
use Datalogix\GuardianOAuth\Actions\Concerns\CallsOAuthProvider;
use Datalogix\GuardianOAuth\Actions\Concerns\ResolvesOAuthProvider;
use Datalogix\GuardianOAuth\Enums\OAuthAccountEvent;
use Datalogix\GuardianOAuth\Exceptions\OAuthException;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthIdentities;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthTokenPayload;
use Datalogix\GuardianOAuth\Support\OAuth\SocialiteDriverResolver;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;

class LinkOAuthProvider
{
    use CallsOAuthProvider;
    use ResolvesOAuthProvider;

    public function __construct(
        protected OAuthIdentities $oauthIdentities,
        protected OAuthTokenPayload $oauthTokenPayload,
        protected SocialiteDriverResolver $driverResolver,
    ) {}

    public function __invoke(Model $user, string $provider): string
    {
        $provider = $this->resolveEnabledOAuthProvider($provider);
        $pending = OAuthPlugin::get()->pullPendingOAuthReturn('link');

        // Started by this user, for this provider: a callback alone must not link anything.
        if (! $pending || $pending['provider'] !== $provider || (string) $pending['user_id'] !== UserAttributes::keyOf($user)) {
            throw OAuthException::returnNotPending();
        }

        $oauthUser = $this->retrieveOAuthUser($provider);
        $providerUserId = (string) $oauthUser->getId();

        if (blank($providerUserId)) {
            throw OAuthException::unableToAuthenticate();
        }

        $this->ensureOAuthUserIsAllowed($provider, $oauthUser);

        $tokens = $this->oauthTokenPayload->toStore(Guardian::getCurrentOrDefaultFortress(), $oauthUser);

        $existing = $this->oauthIdentities->find(Guardian::getCurrentOrDefaultFortress(), $user, $provider);
        $alreadyLinked = $existing !== null && (string) $existing['provider_user_id'] === $providerUserId;

        try {
            $this->oauthIdentities->link(
                Guardian::getCurrentOrDefaultFortress(),
                $user,
                $provider,
                $providerUserId,
                $oauthUser->getEmail(),
                $oauthUser->getName(),
                $oauthUser->getAvatar(),
                $tokens['access_token'],
                $tokens['refresh_token'],
                $tokens['token_expires_at'],
            );
        } catch (QueryException $exception) {
            report($exception);

            throw OAuthException::identityAlreadyLinked();
        }

        // Authorized again, the same account only refreshes what is kept about it.
        if (! $alreadyLinked) {
            Guardian::recordAccountEvent($user, OAuthAccountEvent::OAuthLinked, [
                'provider' => OAuthPlugin::get()->getOAuthProviderLabel($provider),
            ]);
        }

        return $provider;
    }
}
