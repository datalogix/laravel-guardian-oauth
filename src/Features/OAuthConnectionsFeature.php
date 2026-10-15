<?php

namespace Datalogix\GuardianOAuth\Features;

use Datalogix\Guardian\Features\Feature;
use Datalogix\GuardianOAuth\Http\Controllers\OAuthController;
use Datalogix\GuardianOAuth\Http\Responses\OAuthConnectionsResponse;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthIdentities;
use Datalogix\GuardianOAuth\Support\OAuth\ProviderName;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;

class OAuthConnectionsFeature extends Feature
{
    protected function defaultRouteAction()
    {
        return $this->resolveComponent('oauth-connections');
    }

    protected function defaultRouteSlug(): string
    {
        return 'account/connections';
    }

    protected function defaultRouteName(): string
    {
        return 'auth.account.connections';
    }

    protected function defaultResponse(): string
    {
        return OAuthConnectionsResponse::class;
    }

    protected function defaultMaxAttempts(): int|false
    {
        return 10;
    }

    public function usesSignedInLayout(): bool
    {
        return true;
    }

    protected function pageName(): string
    {
        return 'oauth-connections';
    }

    public function hasFeature(): bool
    {
        return parent::hasFeature() && OAuthPlugin::for($this->fortress)->getOAuthFeature()->hasFeature();
    }

    /**
     * @return array<int, array{provider: string, label: string, linked: bool, email: ?string, linkUrl: string}>
     */
    public function connectionsFor(Model $user): array
    {
        $linked = app(OAuthIdentities::class)->linkedTo($this->fortress, $user);

        return array_map(fn (string $provider) => [
            'provider' => $provider,
            'label' => ProviderName::of($provider),
            'linked' => array_key_exists($provider, $linked),
            'email' => $linked[$provider]['email'] ?? null,
            'linkUrl' => $this->getLinkUrl($provider),
        ], OAuthPlugin::for($this->fortress)->getOAuthProviders());
    }

    public function getLinkUrl(string $provider): string
    {
        return $this->fortress->route($this->getEndpointName('link'), ['provider' => $provider]);
    }

    public function registerRoutes(): void
    {
        $middleware = $this->fortress->getAuthenticatedRouteMiddleware();

        $this->registerPageRoute($this->getRouteSlug(), $middleware);

        Route::get($this->getRouteSlug().'/{provider}/link', [OAuthController::class, 'link'])
            ->middleware(array_filter([...$middleware, $this->throttleMiddleware()]))
            ->where('provider', '[A-Za-z0-9_-]+')
            ->name($this->getEndpointName('link'));
    }
}
