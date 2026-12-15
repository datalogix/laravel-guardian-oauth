<?php

namespace Datalogix\GuardianOAuth\Support\OAuth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Support\Database\UserAttributes;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Throwable;

/**
 * The tokens of the providers kept for a user (`storeTokens`), to call the provider on their behalf.
 */
class OAuthTokens
{
    /**
     * Renewed this long before it expires: a request made with it must still find it valid.
     */
    public const EXPIRY_MARGIN_SECONDS = 60;

    public function __construct(
        protected OAuthIdentities $oauthIdentities,
        protected SocialiteDriverResolver $driverResolver,
    ) {}

    public function accessToken(Fortress $fortress, Model $user, string $provider): ?string
    {
        $identity = $this->oauthIdentities->find($fortress, $user, $provider);

        if ($identity === null || $identity['access_token'] === null) {
            return null;
        }

        if (! $this->expired($identity)) {
            return $identity['access_token'];
        }

        // Providers that rotate the refresh token accept each once: two requests renewing at once would lose it.
        return Cache::lock("guardian.{$fortress->getId()}.oauth.refresh.{$provider}.".UserAttributes::keyOf($user), 30)
            ->block(10, fn (): ?string => $this->refresh($fortress, $user, $provider));
    }

    protected function refresh(Fortress $fortress, Model $user, string $provider): ?string
    {
        // Renewed meanwhile by the request that held the lock.
        $identity = $this->oauthIdentities->find($fortress, $user, $provider);

        if ($identity === null || $identity['access_token'] === null) {
            return null;
        }

        if (! $this->expired($identity)) {
            return $identity['access_token'];
        }

        if ($identity['refresh_token'] === null) {
            return null;
        }

        $driver = $this->driverResolver->resolve($provider, OAuthPlugin::for($fortress)->getOAuthFeature()->getCallbackUrl($provider), $fortress);

        // Not `refreshToken()`: its Token takes no refresh token, and most providers send none when renewing.
        if (! method_exists($driver, 'getRefreshTokenResponse')) {
            return null;
        }

        try {
            $response = (array) (fn () => $this->getRefreshTokenResponse($identity['refresh_token']))->call($driver);
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }

        $accessToken = $response['access_token'] ?? null;

        if (! is_string($accessToken) || $accessToken === '') {
            return null;
        }

        $this->oauthIdentities->updateTokens(
            $fortress,
            $user,
            $provider,
            $accessToken,
            is_string($response['refresh_token'] ?? null) ? $response['refresh_token'] : $identity['refresh_token'],
            is_numeric($response['expires_in'] ?? null) ? now()->addSeconds((int) $response['expires_in']) : null,
        );

        return $accessToken;
    }

    /**
     * @param  array{token_expires_at: ?string}  $identity
     */
    protected function expired(array $identity): bool
    {
        return $identity['token_expires_at'] !== null
            && Date::parse($identity['token_expires_at'])->subSeconds(static::EXPIRY_MARGIN_SECONDS)->isPast();
    }
}
