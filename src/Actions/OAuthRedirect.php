<?php

namespace Datalogix\GuardianOAuth\Actions;

use Datalogix\GuardianOAuth\Actions\Concerns\CallsOAuthProvider;
use Datalogix\GuardianOAuth\Actions\Concerns\ResolvesOAuthProvider;
use Datalogix\GuardianOAuth\Support\OAuth\SocialiteDriverResolver;
use Symfony\Component\HttpFoundation\RedirectResponse;

class OAuthRedirect
{
    use CallsOAuthProvider;
    use ResolvesOAuthProvider;

    public function __construct(
        protected SocialiteDriverResolver $driverResolver,
    ) {}

    /**
     * @return RedirectResponse
     */
    public function __invoke(string $provider)
    {
        return $this->redirectToOAuthProvider($this->resolveEnabledOAuthProvider($provider));
    }
}
