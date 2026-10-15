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

class StartOAuthConfirmation
{
    use ResolvesOAuthProvider;

    public function __construct(
        protected OAuthIdentities $oauthIdentities,
        protected SocialiteDriverResolver $driverResolver,
    ) {}

    public function __invoke(Model $user, string $provider)
    {
        $provider = $this->resolveEnabledOAuthProvider($provider);

        if ($this->oauthIdentities->find(Guardian::getCurrentOrDefaultFortress(), $user, $provider) === null) {
            throw OAuthException::notLinked();
        }

        OAuthPlugin::get()->startPendingOAuthReturn('confirm', $user, $provider);

        try {
            return $this->driverResolver->resolve($provider, OAuthPlugin::get()->getOAuthFeature()->getCallbackUrl($provider))->redirect();
        } catch (Throwable $exception) {
            report($exception);

            throw OAuthException::unableToRedirect();
        }
    }
}
