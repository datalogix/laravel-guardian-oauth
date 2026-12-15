<?php

namespace Datalogix\GuardianOAuth\Features;

use Datalogix\Guardian\Features\Feature;
use Datalogix\Guardian\Http\Middleware\RedirectIfAuthenticated;
use Datalogix\GuardianOAuth\Http\Middleware\EnsureOAuthCompleteRegistrationAccess;
use Datalogix\GuardianOAuth\Http\Responses\OAuthCompleteRegistrationResponse;
use Datalogix\GuardianOAuth\OAuthPlugin;

class OAuthCompleteRegistrationFeature extends Feature
{
    protected function defaultRouteSlug(): string
    {
        return 'oauth/complete-registration';
    }

    protected function defaultRouteName(): string
    {
        return 'auth.oauth.complete-registration';
    }

    protected function defaultResponse(): string
    {
        return OAuthCompleteRegistrationResponse::class;
    }

    protected function defaultMaxAttempts(): int|false
    {
        return 5;
    }

    protected function page(): string
    {
        return 'oauth-complete-registration';
    }

    public function isEnabled(): bool
    {
        return parent::isEnabled() && OAuthPlugin::for($this->fortress)->getOAuthFeature()->isEnabled();
    }

    public function registerRoutes(): void
    {
        $this->registerPageRoute($this->getRouteSlug(), [
            RedirectIfAuthenticated::class,
            EnsureOAuthCompleteRegistrationAccess::class,
            $this->throttleMiddleware(),
        ]);
    }
}
