<?php

namespace Datalogix\GuardianOAuth\Support\OAuth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Support\Session\SessionState;
use Datalogix\GuardianOAuth\OAuthPlugin;

class PendingOAuthRegistrationManager
{
    public function __construct(
        protected SessionState $state,
        protected OAuthTokenPayload $oauthTokenPayload,
    ) {}

    /**
     * @param  array<array-key, mixed>  $attributes
     */
    public function start(
        Fortress $fortress,
        string $provider,
        string $providerUserId,
        ?string $email,
        ?string $name,
        ?string $avatar,
        ?string $accessToken = null,
        ?string $refreshToken = null,
        ?\DateTimeInterface $tokenExpiresAt = null,
        ?string $nickname = null,
        bool $asksIdentifier = true,
        array $attributes = [],
    ): void {
        $this->state->start(OAuthPlugin::for($fortress)->getPendingOAuthRegistrationSessionKey(), [
            'provider' => $provider,
            'provider_user_id' => $providerUserId,
            'email' => $email,
            'name' => $name,
            'avatar' => $avatar,
            'nickname' => $nickname,
            'asks_identifier' => $asksIdentifier,
            'attributes' => $attributes,
            'access_token' => $this->oauthTokenPayload->encrypt($accessToken),
            'refresh_token' => $this->oauthTokenPayload->encrypt($refreshToken),
            'token_expires_at' => $tokenExpiresAt?->format(DATE_ATOM),
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function get(Fortress $fortress): ?array
    {
        $session = $this->state->getUnexpired(
            OAuthPlugin::for($fortress)->getPendingOAuthRegistrationSessionKey(),
            OAuthPlugin::for($fortress)->getOAuthCompleteRegistrationExpireSeconds(),
        );

        if ($session === null) {
            return null;
        }

        return [
            ...$session,
            'access_token' => $this->oauthTokenPayload->decrypt($session['access_token'] ?? null),
            'refresh_token' => $this->oauthTokenPayload->decrypt($session['refresh_token'] ?? null),
        ];
    }

    public function clear(Fortress $fortress): void
    {
        $this->state->forget(OAuthPlugin::for($fortress)->getPendingOAuthRegistrationSessionKey());
    }
}
