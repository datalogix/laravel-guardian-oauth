<?php

namespace Datalogix\GuardianOAuth\Actions;

use Datalogix\Guardian\Guardian;
use Datalogix\GuardianOAuth\Actions\Concerns\ResolvesOAuthProvider;
use Datalogix\GuardianOAuth\Exceptions\OAuthException;
use Datalogix\GuardianOAuth\Exceptions\OAuthPasswordConfirmationException;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\SocialiteDriverResolver;
use Illuminate\Database\Eloquent\Model;
use Throwable;

class StartOAuthLink
{
    use ResolvesOAuthProvider;

    public function __construct(
        protected SocialiteDriverResolver $driverResolver,
    ) {}

    public function __invoke(Model $user, string $provider)
    {
        $provider = $this->resolveEnabledOAuthProvider($provider);

        if (! Guardian::passwordWasRecentlyConfirmed()) {
            throw OAuthPasswordConfirmationException::requiredForChangingSignInMethods();
        }

        OAuthPlugin::get()->startPendingOAuthReturn('link', $user, $provider);

        try {
            return $this->driverResolver->resolve($provider, OAuthPlugin::get()->getOAuthFeature()->getCallbackUrl($provider))->redirect();
        } catch (Throwable $exception) {
            report($exception);

            throw OAuthException::unableToRedirect();
        }
    }
}
