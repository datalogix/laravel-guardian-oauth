<?php

namespace Datalogix\GuardianOAuth\Actions;

use Closure;
use Datalogix\Guardian\Enums\Identifier;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Database\UserAttributes;
use Datalogix\Guardian\Support\Flow\LoginAttempt;
use Datalogix\Guardian\Support\Flow\PostAuthenticationFlow;
use Datalogix\Guardian\Support\Flow\PostAuthenticationFlowResult;
use Datalogix\GuardianOAuth\Actions\Concerns\CallsOAuthProvider;
use Datalogix\GuardianOAuth\Actions\Concerns\CreatesOAuthUser;
use Datalogix\GuardianOAuth\Actions\Concerns\ResolvesOAuthProvider;
use Datalogix\GuardianOAuth\Enums\OAuthEmailCollisionPolicy;
use Datalogix\GuardianOAuth\Exceptions\OAuthException;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthIdentities;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthTokenPayload;
use Datalogix\GuardianOAuth\Support\OAuth\PendingOAuthLink;
use Datalogix\GuardianOAuth\Support\OAuth\SocialiteDriverResolver;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Laravel\Socialite\Contracts\User as ProviderUser;

class OAuthCallback
{
    use CallsOAuthProvider;
    use CreatesOAuthUser;
    use ResolvesOAuthProvider;

    protected bool $linkedExistingUser = false;

    /**
     * @var (Model&Authenticatable)|null
     */
    protected ?Authenticatable $createdUser = null;

    public function __construct(
        protected PostAuthenticationFlow $postAuthenticationFlow,
        protected OAuthIdentities $oauthIdentities,
        protected OAuthTokenPayload $oauthTokenPayload,
        protected SocialiteDriverResolver $driverResolver,
        protected PendingOAuthLink $pendingOAuthLink,
    ) {}

    public function __invoke(string $provider, bool $remember = false): PostAuthenticationFlowResult
    {
        $provider = $this->resolveEnabledOAuthProvider($provider);

        // One left by an earlier attempt must not be completed in place of an account this callback finds nowhere.
        OAuthPlugin::get()->clearPendingOAuthRegistration();

        $oauthUser = $this->retrieveOAuthUser($provider);
        $providerUserId = (string) $oauthUser->getId();

        if (blank($providerUserId)) {
            throw OAuthException::unableToAuthenticate();
        }

        $this->ensureOAuthUserIsAllowed($provider, $oauthUser);

        $linkedId = $this->oauthIdentities->findAuthenticatableId(
            Guardian::getCurrentOrDefaultFortress(),
            $provider,
            $providerUserId,
            Guardian::getUserModelClass(),
        );

        $this->linkedExistingUser = false;
        $this->createdUser = null;

        $user = $this->resolveUser($provider, $oauthUser, $providerUserId, $linkedId);

        if ($user instanceof Model && Guardian::cannotAccess($user)) {
            throw OAuthException::cannotAccess();
        }

        if (! $user instanceof Authenticatable) {
            if (OAuthPlugin::get()->hasPendingOAuthRegistration()) {
                return PostAuthenticationFlowResult::pending('oauth-registration');
            }

            throw OAuthException::noAccountFound();
        }

        // Once it is there to stay: listeners send the verification mail, or welcome the user.
        if ($this->createdUser instanceof Authenticatable) {
            $this->fireUserRegistered($this->createdUser);
        }

        // An existing account is linked, or its identity updated, only once the second step is passed too.
        $oauthLink = ! $this->createdUser && $user instanceof Model
            ? $this->pendingOAuthLink->make(Guardian::getCurrentOrDefaultFortress(), $user, $provider, $providerUserId, $oauthUser, $this->linkedExistingUser)
            : null;

        // Like completing the registration: one account made here registers, with the provider.
        return $this->postAuthenticationFlow->handle(
            new LoginAttempt($user, $remember, $this->createdUser instanceof Authenticatable ? 'oauth_register' : 'oauth', array_filter(['oauth_link' => $oauthLink]), ['provider' => OAuthPlugin::get()->getOAuthProviderLabel($provider)]),
        );
    }

    /**
     * Sets `$createdUser` when it creates one.
     *
     * @phpstan-impure
     */
    protected function resolveUser(string $provider, ProviderUser $oauthUser, string $providerUserId, string|int|null $linkedId): ?Authenticatable
    {
        $user = $this->findLinkedUser($linkedId);

        if ($user instanceof Authenticatable) {
            return $user;
        }

        $email = $oauthUser->getEmail();

        if (filled($email)) {
            $existingUser = $this->findUserByEmail($email);

            if ($existingUser instanceof Authenticatable) {
                return $this->resolveEmailCollision($provider, $existingUser, $oauthUser);
            }
        }

        if (! OAuthPlugin::get()->shouldCreateOAuthUserIfMissing()) {
            return null;
        }

        return $this->createUserFromOAuth($provider, $oauthUser, $providerUserId);
    }

    protected function isOAuthEmailVerified(string $provider, ProviderUser $oauthUser): bool
    {
        $raw = $this->rawOf($oauthUser);
        $emailVerifiedUsing = OAuthPlugin::get()->getOAuthEmailVerifiedUsing();

        if ($emailVerifiedUsing instanceof Closure) {
            $verified = $emailVerifiedUsing($oauthUser, $raw, $provider);

            // Null leaves it to the claims, like for the other providers.
            if ($verified !== null) {
                return (bool) $verified;
            }
        }

        // "verified" alone means a verified account for some providers, not the e-mail.
        foreach (['email_verified', 'verified_email'] as $key) {
            if (array_key_exists($key, $raw)) {
                return filter_var($raw[$key], FILTER_VALIDATE_BOOLEAN);
            }
        }

        return false;
    }

    protected function findLinkedUser(string|int|null $linkedId): ?Authenticatable
    {
        if (blank($linkedId)) {
            return null;
        }

        return Guardian::getUserProvider()->retrieveById($linkedId);
    }

    protected function findUserByEmail(string $email): ?Authenticatable
    {
        $modelClass = Guardian::getUserModelClass();

        return $modelClass::query()->where('email', Identifier::Email->normalize($email))->first();
    }

    protected function createUserFromOAuth(
        string $provider,
        ProviderUser $oauthUser,
        string $providerUserId,
    ): ?Authenticatable {
        $email = $oauthUser->getEmail();

        if (blank($email)) {
            return null;
        }

        // An unverified e-mail would let anyone pre-register someone else's account.
        if (! $this->isOAuthEmailVerified($provider, $oauthUser)) {
            $this->warnAboutIgnoredVerifiedClaim($provider, $oauthUser);

            throw OAuthException::emailNotVerified();
        }

        $name = $oauthUser->getName() ?: $oauthUser->getNickname() ?: OAuthPlugin::get()->getOAuthProviderLabel($provider).' User';
        $identifier = $this->generateIdentifier($provider, $providerUserId, $oauthUser->getNickname(), $oauthUser->getName(), $email);
        $attributes = $this->userAttributesFrom($provider, $oauthUser);

        // What can't be made up, like a document number, is asked for, and so are the fields of the registration,
        // like accepting the terms.
        if ($this->asksIdentifier($identifier) || Guardian::getRegistrationFields() !== []) {
            $tokens = $this->oauthTokenPayload->toStore(Guardian::getCurrentOrDefaultFortress(), $oauthUser);

            OAuthPlugin::get()->startPendingOAuthRegistration(
                provider: $provider,
                providerUserId: $providerUserId,
                email: Identifier::Email->normalize($email),
                name: $name,
                avatar: $oauthUser->getAvatar(),
                accessToken: $tokens['access_token'],
                refreshToken: $tokens['refresh_token'],
                tokenExpiresAt: $tokens['token_expires_at'],
                nickname: $oauthUser->getNickname(),
                asksIdentifier: $this->asksIdentifier($identifier),
                attributes: $attributes,
            );

            return null;
        }

        return $this->createdUser = $this->createOAuthUser(
            $provider,
            $name,
            $email,
            $identifier,
            [],
            fn (Model&Authenticatable $user) => $this->storeIdentity($provider, $providerUserId, $oauthUser, $user),
            $attributes,
        );
    }

    /**
     * Kept with the pending registration too: the page completing it has no provider user.
     *
     * @return array<array-key, mixed>
     */
    protected function userAttributesFrom(string $provider, ProviderUser $oauthUser): array
    {
        $userAttributesUsing = OAuthPlugin::get()->getOAuthUserAttributesUsing();

        return $userAttributesUsing instanceof Closure ? (array) $userAttributesUsing($oauthUser, $this->rawOf($oauthUser), $provider) : [];
    }

    protected function storeIdentity(string $provider, string $providerUserId, ProviderUser $oauthUser, Authenticatable $user): void
    {
        if (! $user instanceof Model) {
            return;
        }

        $tokens = $this->oauthTokenPayload->toStore(Guardian::getCurrentOrDefaultFortress(), $oauthUser);

        try {
            $this->oauthIdentities->link(
                Guardian::getCurrentOrDefaultFortress(),
                $user,
                $provider,
                $providerUserId,
                $oauthUser->getEmail(),
                $oauthUser->getName(),
                $oauthUser->getAvatar(),
                $tokens['access_token'],
                $tokens['refresh_token'],
                $tokens['token_expires_at'],
            );
        } catch (QueryException $exception) {
            report($exception);

            throw OAuthException::identityAlreadyLinked();
        }
    }

    protected function resolveEmailCollision(string $provider, Authenticatable $user, ProviderUser $oauthUser): ?Authenticatable
    {
        return match (OAuthPlugin::get()->getOAuthEmailCollisionPolicy()) {
            OAuthEmailCollisionPolicy::LinkExisting => $this->linkExistingIfAllowed($provider, $user, $oauthUser),
            OAuthEmailCollisionPolicy::DenyWithError => throw OAuthException::emailAlreadyExists(),
            OAuthEmailCollisionPolicy::RequireManualLink => throw OAuthException::manualLinkRequired(),
        };
    }

    protected function linkExistingIfAllowed(string $provider, Authenticatable $user, ProviderUser $oauthUser): Authenticatable
    {
        if (! $this->isOAuthEmailVerified($provider, $oauthUser)) {
            $this->warnAboutIgnoredVerifiedClaim($provider, $oauthUser);

            throw OAuthException::emailAlreadyExists();
        }

        // Anyone could have registered with this e-mail and a password of their own, and would keep it after the link.
        if (! $this->localEmailIsVerified($user)) {
            throw OAuthException::manualLinkRequired();
        }

        $this->linkedExistingUser = true;

        return $user;
    }

    /**
     * Also for a model without `MustVerifyEmail`, like Laravel's default one, that keeps the column.
     */
    protected function localEmailIsVerified(Authenticatable $user): bool
    {
        if ($user instanceof MustVerifyEmail) {
            return $user->hasVerifiedEmail();
        }

        return $user instanceof Model
            && $this->hasEmailVerifiedColumn($user::class)
            && filled(UserAttributes::get($user, 'email_verified_at'));
    }

    protected function warnAboutIgnoredVerifiedClaim(string $provider, ProviderUser $oauthUser): void
    {
        $raw = $this->rawOf($oauthUser);

        if (OAuthPlugin::get()->getOAuthEmailVerifiedUsing() instanceof Closure || ! array_key_exists('verified', $raw)) {
            return;
        }

        logger()->warning(
            "Guardian did not link or create a user for the [{$provider}] account, because its e-mail is not verified. ".
            'The provider sent a [verified] claim, which Guardian does not trust on its own: if it means the e-mail is verified, '.
            'say so with the emailVerifiedUsing option of OAuthPlugin::make().'
        );
    }
}
