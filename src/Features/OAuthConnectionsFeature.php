<?php

namespace Datalogix\GuardianOAuth\Features;

use Datalogix\Guardian\Features\Feature;
use Datalogix\GuardianOAuth\Http\Controllers\OAuthController;
use Datalogix\GuardianOAuth\Http\Responses\OAuthConnectionsResponse;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthIdentities;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;

class OAuthConnectionsFeature extends Feature
{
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

    public function usesAuthenticatedLayout(): bool
    {
        return true;
    }

    protected function page(): string
    {
        return 'oauth-connections';
    }

    public function isEnabled(): bool
    {
        return parent::isEnabled() && OAuthPlugin::for($this->fortress)->getOAuthFeature()->isEnabled();
    }

    /**
     * The providers the fortress offers, then those linked that it no longer offers: they can only be unlinked.
     *
     * @return array<int, array{provider: string, driver: string, label: string, linked: bool, email: ?string, linkUrl: string}>
     */
    public function connectionsFor(Model $user): array
    {
        $linked = app(OAuthIdentities::class)->linkedTo($this->fortress, $user);
        $offered = OAuthPlugin::for($this->fortress)->getOAuthProviders();

        return array_map(fn (string $provider): array => [
            'provider' => $provider,
            'driver' => OAuthPlugin::for($this->fortress)->getOAuthProviderOptions($provider)['driver'],
            'label' => OAuthPlugin::for($this->fortress)->getOAuthProviderLabel($provider),
            'linked' => array_key_exists($provider, $linked),
            'email' => $linked[$provider]['email'] ?? null,
            'linkUrl' => $this->getLinkUrl($provider),
        ], [...$offered, ...array_diff(array_keys($linked), $offered)]);
    }

    public function getLinkUrl(string $provider): string
    {
        return $this->fortress->route($this->getEndpointName('link'), ['provider' => $provider]);
    }

    public function registerRoutes(): void
    {
        $middleware = $this->fortress->getAuthenticatedMiddleware();

        $this->registerPageRoute($this->getRouteSlug(), $middleware);

        // Posted, with the CSRF token: another site must not start linking the provider account its visitor is logged in to.
        Route::post($this->getRouteSlug().'/{provider}/link', [OAuthController::class, 'link'])
            ->middleware(array_filter([...$middleware, $this->throttleMiddleware()]))
            ->where('provider', '[A-Za-z0-9_-]+')
            ->name($this->getEndpointName('link'));
    }
}
