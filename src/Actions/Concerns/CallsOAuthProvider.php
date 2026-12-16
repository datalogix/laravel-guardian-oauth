<?php

namespace Datalogix\GuardianOAuth\Actions\Concerns;

use Datalogix\GuardianOAuth\Exceptions\OAuthException;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\SocialiteDriverResolver;
use Laravel\Socialite\Contracts\User as ProviderUser;
use Laravel\Socialite\Two\InvalidStateException;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Throwable;

/**
 * @property SocialiteDriverResolver $driverResolver
 */
trait CallsOAuthProvider
{
    /**
     * `$reauthenticate` asks the provider to authenticate the user again, when it accepts it: an open session there
     * must not confirm the password by itself.
     *
     * @return RedirectResponse
     */
    protected function redirectToOAuthProvider(string $provider, bool $reauthenticate = false)
    {
        try {
            return $this->driverResolver->resolve($provider, OAuthPlugin::get()->getOAuthFeature()->getCallbackUrl($provider), reauthenticate: $reauthenticate)->redirect();
        } catch (Throwable $exception) {
            $this->reportUnexpectedOAuthFailure($exception);

            throw OAuthException::unableToRedirect();
        }
    }

    protected function retrieveOAuthUser(string $provider): ProviderUser
    {
        // Users who cancel on the provider come back with `error` (OAuth 2) or `denied` (OAuth 1): nothing to ask it then.
        if (request()->filled('error') || request()->filled('denied')) {
            throw OAuthException::unableToAuthenticate();
        }

        try {
            return $this->driverResolver->resolve($provider, OAuthPlugin::get()->getOAuthFeature()->getCallbackUrl($provider))->user();
        } catch (Throwable $exception) {
            $this->reportUnexpectedOAuthFailure($exception);

            throw OAuthException::unableToAuthenticate();
        }
    }

    /**
     * The claims the provider sent, as `emailVerifiedUsing`, `allowUsing` and `userAttributesUsing` get them.
     *
     * @return array<array-key, mixed>
     */
    protected function rawOf(ProviderUser $oauthUser): array
    {
        return method_exists($oauthUser, 'getRaw') ? (array) $oauthUser->getRaw() : [];
    }

    /**
     * Before anything is found, made or linked with it, like an account of another company's domain.
     */
    protected function ensureOAuthUserIsAllowed(string $provider, ProviderUser $oauthUser): void
    {
        $allowUsing = OAuthPlugin::get()->getOAuthAllowUsing();

        if ($allowUsing instanceof \Closure && ! $allowUsing($oauthUser, $this->rawOf($oauthUser), $provider)) {
            throw OAuthException::notAllowed();
        }
    }

    /**
     * A stale state, like a callback opened twice or from another browser, is the user's doing, not a bug to report.
     */
    protected function reportUnexpectedOAuthFailure(Throwable $exception): void
    {
        if (! $exception instanceof InvalidStateException) {
            report($exception);
        }
    }
}
