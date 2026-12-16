<?php

namespace Datalogix\GuardianOAuth\Features;

use Closure;
use Datalogix\Guardian\Features\Feature;
use Datalogix\Guardian\Http\Middleware\RedirectIfAuthenticated;
use Datalogix\Guardian\Http\Responses\LoginResponse;
use Datalogix\GuardianOAuth\Http\Controllers\OAuthController;
use Datalogix\GuardianOAuth\Http\Middleware\RedirectIfAuthenticatedUnlessOAuthReturn;
use Datalogix\GuardianOAuth\Http\Middleware\RestorePostedOAuthCallback;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthIdentities;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use InvalidArgumentException;

class OAuthFeature extends Feature
{
    protected function defaultRouteAction(): string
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

    protected function page(): string
    {
        return 'oauth';
    }

    /**
     * The buttons to log in, or register, with each provider.
     *
     * @return array<int, array{name: string, driver: string, label: string, url: string}>
     */
    public function getProviderLinks(): array
    {
        $providers = $this->isEnabled() ? OAuthPlugin::for($this->fortress)->getOAuthProviders() : [];

        return array_map(fn (string $provider): array => [
            'name' => $provider,
            'driver' => OAuthPlugin::for($this->fortress)->getOAuthProviderOptions($provider)['driver'],
            'label' => OAuthPlugin::for($this->fortress)->getOAuthProviderLabel($provider),
            'url' => $this->getRedirectUrl($provider),
        ], $providers);
    }

    /**
     * Keyed by provider: what the buttons link to, the routes of this fortress.
     *
     * @return array<string, string>
     */
    public function getRedirectUrls(): array
    {
        $providers = $this->isEnabled() ? OAuthPlugin::for($this->fortress)->getOAuthProviders() : [];

        return array_combine($providers, array_map($this->getRedirectUrl(...), $providers));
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
     * A logged-in user comes back to the callback to link a provider or confirm who they are:
     * only Guardian's controller handles that.
     */
    public function handlesAuthenticatedReturns(): bool
    {
        $action = $this->getRouteAction();

        return is_string($action) && is_a($action, OAuthController::class, true);
    }

    public function canConfirmPasswords(): bool
    {
        return $this->isEnabled()
            && $this->handlesAuthenticatedReturns()
            && $this->fortress->getConfirmPasswordFeature()->isEnabled();
    }

    public function getConfirmUrl(string $provider): ?string
    {
        return $this->canConfirmPasswords()
            ? $this->getEndpointUrl('confirm', ['provider' => $provider])
            : null;
    }

    /**
     * The buttons to confirm the password with each linked provider: posted, unlike those to log in.
     *
     * @return array<int, array{name: string, driver: string, label: string, url: ?string, method: string}>
     */
    public function confirmationProvidersFor(?Authenticatable $user): array
    {
        if (! $user instanceof Model || ! $this->canConfirmPasswords()) {
            return [];
        }

        $linked = app(OAuthIdentities::class)->linkedTo($this->fortress, $user);

        return array_values(array_map(fn (string $provider): array => [
            'name' => $provider,
            'driver' => OAuthPlugin::for($this->fortress)->getOAuthProviderOptions($provider)['driver'],
            'label' => OAuthPlugin::for($this->fortress)->getOAuthProviderLabel($provider),
            'url' => $this->getConfirmUrl($provider),
            'method' => 'post',
        ], array_filter(OAuthPlugin::for($this->fortress)->getOAuthProviders(), fn (string $provider): bool => array_key_exists($provider, $linked))));
    }

    public function registerRoutes(): void
    {
        $action = $this->getRouteAction();

        if ($action instanceof Closure || is_array($action)) {
            throw new InvalidArgumentException('The OAuth feature route action must be a single controller class name with redirect() and callback() methods — a Closure or a [class, method] array cannot handle both the redirect and callback routes.');
        }

        Route::prefix(trim($this->getRouteSlug(), '/'))
            ->group(function () use ($action): void {
                Route::get('{provider}/redirect', [$action, 'redirect'])
                    ->middleware(array_filter([RedirectIfAuthenticated::class, $this->throttleMiddleware()]))
                    ->where('provider', '[A-Za-z0-9_-]+')
                    ->name($this->getEndpointName('redirect'));

                Route::get('{provider}/callback', [$action, 'callback'])
                    // First, so what was posted is used once even when the user is sent elsewhere.
                    ->middleware(array_filter([RestorePostedOAuthCallback::class, RedirectIfAuthenticatedUnlessOAuthReturn::class, $this->throttleMiddleware()]))
                    ->where('provider', '[A-Za-z0-9_-]+')
                    ->name($this->getEndpointName('callback'));

                // Providers answering with `response_mode=form_post`, like Apple, post the callback from their site:
                // the session cookie isn't sent then, and a session started here would replace it. What they post is kept
                // in the cache, its key alone in the URL.
                Route::post('{provider}/callback', [OAuthController::class, 'formPostCallback'])
                    // Laravel 13 checks the forgery with PreventRequestForgery, Laravel 12 with ValidateCsrfToken.
                    ->withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class, ValidateCsrfToken::class])
                    ->middleware(array_filter([$this->throttleMiddleware()]))
                    ->where('provider', '[A-Za-z0-9_-]+')
                    ->name($this->getEndpointName('form-post-callback'));

                if ($this->canConfirmPasswords()) {
                    // Posted, with the CSRF token: another site must not confirm the password for its visitor.
                    Route::post('{provider}/confirm', [OAuthController::class, 'confirm'])
                        ->middleware(array_filter([...$this->fortress->getAuthenticatedMiddlewareBeforeRequirements(), $this->throttleMiddleware()]))
                        ->where('provider', '[A-Za-z0-9_-]+')
                        ->name($this->getEndpointName('confirm'));
                }
            });
    }
}
