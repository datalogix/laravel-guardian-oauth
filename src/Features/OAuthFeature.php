<?php

namespace Datalogix\GuardianOAuth\Features;

use Closure;
use Datalogix\Guardian\Features\Feature;
use Datalogix\Guardian\Http\Middleware\RedirectIfAuthenticated;
use Datalogix\Guardian\Http\Responses\LoginResponse;
use Datalogix\GuardianOAuth\Http\Controllers\OAuthController;
use Datalogix\GuardianOAuth\Http\Middleware\RedirectIfAuthenticatedUnlessOAuthReturn;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthIdentities;
use Datalogix\GuardianOAuth\Support\OAuth\ProviderName;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;

class OAuthFeature extends Feature
{
    protected function defaultRouteAction()
    {
        return OAuthController::class;
    }

    protected function defaultRouteSlug(): string
    {
        return 'oauth';
    }

    protected function defaultRouteName(): string
    {
        return 'auth.oauth';
    }

    protected function defaultResponse(): string
    {
        return LoginResponse::class;
    }

    protected function defaultMaxAttempts(): int|false
    {
        return 30;
    }

    protected function pageName(): string
    {
        return 'oauth';
    }

    /**
     * Keyed by provider: what the buttons link to, the routes of this fortress.
     *
     * @return array<string, string>
     */
    /**
     * The buttons to sign in, or up, with each provider.
     *
     * @return array<int, array{name: string, label: string, url: string}>
     */
    public function getProviderLinks(): array
    {
        $providers = $this->hasFeature() ? OAuthPlugin::for($this->fortress)->getOAuthProviders() : [];

        return array_map(fn (string $provider) => [
            'name' => $provider,
            'label' => ProviderName::of($provider),
            'url' => $this->getRedirectUrl($provider),
        ], array_values($providers));
    }

    public function getRedirectUrls(): array
    {
        $providers = $this->hasFeature() ? OAuthPlugin::for($this->fortress)->getOAuthProviders() : [];

        return array_combine($providers, array_map(fn (string $provider) => $this->getRedirectUrl($provider), $providers));
    }

    public function getRedirectUrl(string $provider): string
    {
        return $this->getEndpointUrl('redirect', ['provider' => $provider]);
    }

    public function getCallbackUrl(string $provider): string
    {
        return $this->getEndpointUrl('callback', ['provider' => $provider]);
    }

    /**
     * A signed-in user comes back to the callback to link a provider or confirm who they are:
     * only Guardian's controller handles that.
     */
    public function handlesSignedInReturns(): bool
    {
        $action = $this->getRouteAction();

        return is_string($action) && is_a($action, OAuthController::class, true);
    }

    public function canConfirmPasswords(): bool
    {
        return $this->hasFeature()
            && $this->handlesSignedInReturns()
            && $this->fortress->getPasswordConfirmationFeature()->hasFeature();
    }

    public function getConfirmUrl(string $provider): ?string
    {
        return $this->canConfirmPasswords()
            ? $this->getEndpointUrl('confirm', ['provider' => $provider])
            : null;
    }

    /**
     * @return array<int, array{name: string, label: string, url: string}>
     */
    public function confirmationProvidersFor(?Authenticatable $user): array
    {
        if (! $user instanceof Model || ! $this->canConfirmPasswords()) {
            return [];
        }

        $linked = app(OAuthIdentities::class)->linkedTo($this->fortress, $user);

        return array_values(array_map(fn (string $provider) => [
            'name' => $provider,
            'label' => ProviderName::of($provider),
            'url' => $this->getConfirmUrl($provider),
        ], array_filter(OAuthPlugin::for($this->fortress)->getOAuthProviders(), fn (string $provider) => array_key_exists($provider, $linked))));
    }

    public function registerRoutes(): void
    {
        $action = $this->getRouteAction();

        if ($action instanceof Closure || is_array($action)) {
            throw new InvalidArgumentException('The OAuth feature route action must be a single controller class name with redirect() and callback() methods — a Closure or a [class, method] array cannot handle both the redirect and callback routes.');
        }

        Route::prefix(trim($this->getRouteSlug(), '/'))
            ->group(function () use ($action) {
                Route::get('{provider}/redirect', [$action, 'redirect'])
                    ->middleware(array_filter([RedirectIfAuthenticated::class, $this->throttleMiddleware()]))
                    ->where('provider', '[A-Za-z0-9_-]+')
                    ->name($this->getEndpointName('redirect'));

                Route::get('{provider}/callback', [$action, 'callback'])
                    ->middleware(array_filter([RedirectIfAuthenticatedUnlessOAuthReturn::class, $this->throttleMiddleware()]))
                    ->where('provider', '[A-Za-z0-9_-]+')
                    ->name($this->getEndpointName('callback'));

                if ($this->canConfirmPasswords()) {
                    Route::get('{provider}/confirm', [OAuthController::class, 'confirm'])
                        ->middleware(array_filter([...$this->fortress->getAuthMiddleware(), $this->throttleMiddleware()]))
                        ->where('provider', '[A-Za-z0-9_-]+')
                        ->name($this->getEndpointName('confirm'));
                }
            });
    }
}
