<?php

namespace Datalogix\GuardianOAuth\Actions;

use Datalogix\GuardianOAuth\Actions\Concerns\ResolvesOAuthProvider;
use Datalogix\GuardianOAuth\Exceptions\OAuthException;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\SocialiteDriverResolver;
use Throwable;

class OAuthRedirect
{
    use ResolvesOAuthProvider;

    public function __construct(
        protected SocialiteDriverResolver $driverResolver,
    ) {}

    public function __invoke(string $provider)
    {
        $provider = $this->resolveEnabledOAuthProvider($provider);

        try {
            $callbackUrl = OAuthPlugin::get()->getOAuthFeature()->getCallbackUrl($provider);

            return $this->driverResolver->resolve($provider, $callbackUrl)->redirect();
        } catch (Throwable $exception) {
            report($exception);

            throw OAuthException::unableToRedirect();
        }
    }
}
