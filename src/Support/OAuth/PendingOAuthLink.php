<?php

namespace Datalogix\GuardianOAuth\Support\OAuth;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianOAuth\Enums\OAuthAccountEvent;
use Datalogix\GuardianOAuth\Exceptions\OAuthException;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Laravel\Socialite\Contracts\User as ProviderUser;

/**
 * The identity a social sign-in links, stored only once the user passed the authentication steps too:
 * linking it before would let whoever controls the provider account bind it to an account they cannot enter.
 */
class PendingOAuthLink
{
    public function __construct(
        protected OAuthIdentities $oauthIdentities,
        protected OAuthTokenPayload $oauthTokenPayload,
    ) {}

    public function make(Fortress $fortress, Model $user, string $provider, string $providerUserId, ProviderUser $oauthUser, bool $linksExistingUser): array
    {
        $tokens = OAuthPlugin::for($fortress)->shouldStoreOAuthTokens()
            ? $this->oauthTokenPayload->fromProviderUser($oauthUser)
            : ['access_token' => null, 'refresh_token' => null, 'token_expires_at' => null];

        return [
            'user_id' => $user->getAuthIdentifier(),
            'provider' => $provider,
            'provider_user_id' => $providerUserId,
            'email' => $oauthUser->getEmail(),
            'name' => $oauthUser->getName(),
            'avatar' => $oauthUser->getAvatar(),
            // Encrypted here: the session store keeps values as they are unless sessions are encrypted.
            'access_token' => $this->encrypt($tokens['access_token']),
            'refresh_token' => $this->encrypt($tokens['refresh_token']),
            'token_expires_at' => $tokens['token_expires_at']?->format(DATE_ATOM),
            'links_existing_user' => $linksExistingUser,
        ];
    }

    public function complete(Fortress $fortress, Model $user, array $link): void
    {
        if ((string) ($link['user_id'] ?? '') !== (string) $user->getAuthIdentifier()) {
            return;
        }

        try {
            $this->oauthIdentities->link(
                $fortress,
                $user,
                $link['provider'],
                $link['provider_user_id'],
                $link['email'] ?? null,
                $link['name'] ?? null,
                $link['avatar'] ?? null,
                $this->decrypt($link['access_token'] ?? null),
                $this->decrypt($link['refresh_token'] ?? null),
                isset($link['token_expires_at']) ? Carbon::parse($link['token_expires_at']) : null,
            );
        } catch (QueryException $exception) {
            report($exception);

            throw OAuthException::identityAlreadyLinked();
        }

        if ($link['links_existing_user'] ?? false) {
            $fortress->recordAccountEvent($user, OAuthAccountEvent::OAuthLinked, [
                'provider' => ProviderName::of($link['provider']),
            ]);
        }
    }

    protected function encrypt(?string $token): ?string
    {
        return $token === null ? null : Crypt::encryptString($token);
    }

    protected function decrypt(?string $token): ?string
    {
        if ($token === null) {
            return null;
        }

        try {
            return Crypt::decryptString($token);
        } catch (DecryptException) {
            return null;
        }
    }
}
