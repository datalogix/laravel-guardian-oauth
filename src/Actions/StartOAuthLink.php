<?php

namespace Datalogix\GuardianOAuth\Actions;

use Datalogix\Guardian\Guardian;
use Datalogix\GuardianOAuth\Actions\Concerns\CallsOAuthProvider;
use Datalogix\GuardianOAuth\Actions\Concerns\ResolvesOAuthProvider;
use Datalogix\GuardianOAuth\Exceptions\OAuthPasswordConfirmationException;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\SocialiteDriverResolver;
use Illuminate\Database\Eloquent\Model;
use Symfony\Component\HttpFoundation\RedirectResponse;

class StartOAuthLink
{
    use CallsOAuthProvider;
    use ResolvesOAuthProvider;

    public function __construct(
        protected SocialiteDriverResolver $driverResolver,
    ) {}

    /**
     * @return RedirectResponse
     */
    public function __invoke(Model $user, string $provider)
    {
        $provider = $this->resolveEnabledOAuthProvider($provider);

        if (! Guardian::passwordWasRecentlyConfirmed()) {
            throw OAuthPasswordConfirmationException::requiredForChangingLoginMethods();
        }

        OAuthPlugin::get()->startPendingOAuthReturn('link', $user, $provider);

        return $this->redirectToOAuthProvider($provider);
    }
}
