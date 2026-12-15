<?php

namespace Datalogix\GuardianOAuth\Support\OAuth;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Laravel\Socialite\Contracts\User as ProviderUser;
use Laravel\Socialite\One\User as OAuthOneUser;
use Laravel\Socialite\Two\User as OAuthTwoUser;

class OAuthTokenPayload
{
    /**
     * The tokens to keep for the fortress: none unless it stores them (`storeTokens`).
     *
     * @return array{access_token: ?string, refresh_token: ?string, token_expires_at: ?\DateTimeInterface}
     */
    public function toStore(Fortress $fortress, ProviderUser $oauthUser): array
    {
        return OAuthPlugin::for($fortress)->shouldStoreOAuthTokens()
            ? $this->fromProviderUser($oauthUser)
            : $this->empty();
    }

    /**
     * @return array{access_token: ?string, refresh_token: ?string, token_expires_at: ?\DateTimeInterface}
     */
    public function fromProviderUser(ProviderUser $oauthUser): array
    {
        // Socialite documents its tokens as a string and the expiry as an int, but providers may leave them null.
        if ($oauthUser instanceof OAuthTwoUser) {
            return [
                'access_token' => is_string($oauthUser->token) ? $oauthUser->token : null, // @phpstan-ignore function.alreadyNarrowedType
                'refresh_token' => is_string($oauthUser->refreshToken) ? $oauthUser->refreshToken : null, // @phpstan-ignore function.alreadyNarrowedType
                'token_expires_at' => is_int($oauthUser->expiresIn) ? now()->addSeconds($oauthUser->expiresIn) : null, // @phpstan-ignore function.alreadyNarrowedType
            ];
        }

        if ($oauthUser instanceof OAuthOneUser) {
            return [
                'access_token' => is_string($oauthUser->token) ? $oauthUser->token : null, // @phpstan-ignore function.alreadyNarrowedType
                'refresh_token' => null,
                'token_expires_at' => null,
            ];
        }

        return $this->empty();
    }

    /**
     * @return array{access_token: null, refresh_token: null, token_expires_at: null}
     */
    public function empty(): array
    {
        return ['access_token' => null, 'refresh_token' => null, 'token_expires_at' => null];
    }

    /**
     * Encrypted wherever it is kept: the session store keeps values as they are unless sessions are encrypted.
     */
    public function encrypt(?string $token): ?string
    {
        return $token === null ? null : Crypt::encryptString($token);
    }

    /**
     * Null for one the key no longer opens, reported when asked: a stored token lost is worth knowing of.
     */
    public function decrypt(?string $token, bool $report = false): ?string
    {
        if ($token === null) {
            return null;
        }

        try {
            return Crypt::decryptString($token);
        } catch (DecryptException $exception) {
            if ($report) {
                report($exception);
            }

            return null;
        }
    }
}
