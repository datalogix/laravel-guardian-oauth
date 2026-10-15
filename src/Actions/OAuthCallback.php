<?php

namespace Datalogix\GuardianOAuth\Actions;

use Closure;
use Datalogix\Guardian\Actions\Concerns\CreatesAuthenticatableUser;
use Datalogix\Guardian\Actions\Concerns\HasModelColumns;
use Datalogix\Guardian\Enums\IdentifierKey;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\AuthenticationFlowResult;
use Datalogix\Guardian\Support\PostAuthenticationFlow;
use Datalogix\Guardian\Support\UserAttributes;
use Datalogix\GuardianOAuth\Actions\Concerns\ResolvesOAuthProvider;
use Datalogix\GuardianOAuth\Enums\OAuthEmailCollisionPolicy;
use Datalogix\GuardianOAuth\Exceptions\OAuthException;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthIdentities;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthTokenPayload;
use Datalogix\GuardianOAuth\Support\OAuth\PendingOAuthLink;
use Datalogix\GuardianOAuth\Support\OAuth\ProviderName;
use Datalogix\GuardianOAuth\Support\OAuth\SocialiteDriverResolver;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Socialite\Contracts\User as ProviderUser;
use Throwable;

class OAuthCallback
{
    use CreatesAuthenticatableUser;
    use HasModelColumns;
    use ResolvesOAuthProvider;

    protected bool $linkedExistingUser = false;

    protected ?Authenticatable $createdUser = null;

    public function __construct(
        protected PostAuthenticationFlow $postAuthenticationFlow,
        protected OAuthIdentities $oauthIdentities,
        protected OAuthTokenPayload $oauthTokenPayload,
        protected SocialiteDriverResolver $driverResolver,
        protected PendingOAuthLink $pendingOAuthLink,
    ) {}

    public function __invoke(string $provider, bool $remember = false): AuthenticationFlowResult
    {
        $provider = $this->resolveEnabledOAuthProvider($provider);

        // One left by an earlier attempt must not be completed in place of an account this callback finds nowhere.
        OAuthPlugin::get()->clearPendingOAuthRegistration();

        $oauthUser = $this->retrieveOAuthUser($provider);
        $providerUserId = (string) $oauthUser->getId();

        if (blank($providerUserId)) {
            throw OAuthException::unableToAuthenticate();
        }

        $linkedId = $this->oauthIdentities->findAuthenticatableId(
            Guardian::getCurrentOrDefaultFortress(),
            $provider,
            $providerUserId,
            Guardian::authModelClass(),
        );

        $this->linkedExistingUser = false;
        $this->createdUser = null;

        $user = Guardian::wrapInDatabaseTransaction(function () use ($provider, $oauthUser, $providerUserId, $linkedId) {
            $user = $this->resolveUser($provider, $oauthUser, $providerUserId, $linkedId);

            if (! $user) {
                return null;
            }

            if ($user instanceof Model && Guardian::cannotAccess($user)) {
                throw OAuthException::cannotAccess();
            }

            // Together: a user created here without its identity could never sign in with the provider.
            if ($this->createdUser) {
                $this->storeIdentity($provider, $providerUserId, $oauthUser, $user);
            }

            return $user;
        });

        if (! $user) {
            if (OAuthPlugin::get()->hasPendingOAuthRegistration()) {
                return AuthenticationFlowResult::pending('oauth-registration');
            }

            throw OAuthException::noAccountFound();
        }

        // Once it is there to stay: listeners send the verification mail, or welcome the user.
        if ($this->createdUser) {
            $this->fireUserRegistered($this->createdUser);
        }

        // An existing account is linked, or its identity updated, only once the second step is passed too.
        $oauthLink = ! $this->createdUser && $user instanceof Model
            ? $this->pendingOAuthLink->make(Guardian::getCurrentOrDefaultFortress(), $user, $provider, $providerUserId, $oauthUser, $this->linkedExistingUser)
            : null;

        // Like completing the registration: one account made here signs up, with the provider.
        return $this->postAuthenticationFlow->handle(
            $user,
            $remember,
            $this->createdUser ? 'oauth_sign_up' : 'oauth',
            array_filter(['oauth_link' => $oauthLink]),
            ['provider' => ProviderName::of($provider)],
        );
    }

    protected function resolveUser(string $provider, ProviderUser $oauthUser, string $providerUserId, string|int|null $linkedId): ?Authenticatable
    {
        $user = $this->findLinkedUser($linkedId);

        if ($user) {
            return $user;
        }

        $email = $oauthUser->getEmail();

        if (filled($email)) {
            $existingUser = $this->findUserByEmail($email);

            if ($existingUser) {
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
        $raw = method_exists($oauthUser, 'getRaw') ? (array) $oauthUser->getRaw() : [];
        $emailVerifiedUsing = OAuthPlugin::get()->getOAuthEmailVerifiedUsing();

        if ($emailVerifiedUsing instanceof Closure) {
            return (bool) $emailVerifiedUsing($oauthUser, $raw, $provider);
        }

        // "verified" alone means a verified account for some providers, not the e-mail.
        foreach (['email_verified', 'verified_email'] as $key) {
            if (array_key_exists($key, $raw)) {
                return filter_var($raw[$key], FILTER_VALIDATE_BOOLEAN);
            }
        }

        return false;
    }

    protected function retrieveOAuthUser(string $provider): ProviderUser
    {
        try {
            $callbackUrl = OAuthPlugin::get()->getOAuthFeature()->getCallbackUrl($provider);

            return $this->driverResolver->resolve($provider, $callbackUrl)->user();
        } catch (Throwable $exception) {
            report($exception);

            throw OAuthException::unableToAuthenticate();
        }
    }

    protected function findLinkedUser(string|int|null $linkedId): ?Authenticatable
    {
        if (blank($linkedId)) {
            return null;
        }

        return Guardian::authProvider()->retrieveById($linkedId);
    }

    protected function findUserByEmail(string $email): ?Authenticatable
    {
        $modelClass = Guardian::authModelClass();

        return $modelClass::query()->where('email', IdentifierKey::Email->normalize($email))->first();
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

        $modelClass = Guardian::authModelClass();
        $name = $oauthUser->getName() ?: $oauthUser->getNickname() ?: ProviderName::of($provider).' User';

        $attributes = [
            'name' => $name,
            'email' => IdentifierKey::Email->normalize($email),
            UserAttributes::passwordColumn($modelClass) => Hash::make(Str::random(64)),
        ];

        $identifierKey = Guardian::getIdentifierKey();

        // What can't be made up, like a document number, is asked for.
        if ($identifierKey !== IdentifierKey::Email && ! $identifierKey->canBeGenerated()) {
            $accessToken = null;
            $refreshToken = null;
            $tokenExpiresAt = null;

            if (OAuthPlugin::get()->shouldStoreOAuthTokens()) {
                $tokenPayload = $this->oauthTokenPayload->fromProviderUser($oauthUser);
                $accessToken = $tokenPayload['access_token'];
                $refreshToken = $tokenPayload['refresh_token'];
                $tokenExpiresAt = $tokenPayload['token_expires_at'];
            }

            OAuthPlugin::get()->startPendingOAuthRegistration(
                provider: $provider,
                providerUserId: $providerUserId,
                email: IdentifierKey::Email->normalize($email),
                name: $name,
                avatar: $oauthUser->getAvatar(),
                accessToken: $accessToken,
                refreshToken: $refreshToken,
                tokenExpiresAt: $tokenExpiresAt,
            );

            return null;
        }

        if ($identifierKey !== IdentifierKey::Email) {
            $attributes[$identifierKey->value] = $this->generateUsername(
                $oauthUser,
                $provider,
                $providerUserId,
                $modelClass,
                $identifierKey->value,
            );
        }

        $guardianAttributes = $this->hasEmailVerifiedColumn($modelClass) ? ['email_verified_at' => now()] : [];

        $user = $this->createAuthenticatableUser(
            $modelClass,
            $attributes,
            OAuthException::cannotAccess(...),
            fn () => $this->findUserByEmail($email) ? OAuthException::emailAlreadyExists() : OAuthException::unableToAuthenticate(),
            OAuthException::unableToAuthenticate(...),
            guardianAttributes: $guardianAttributes,
        );

        return $this->createdUser = $user;
    }

    protected function storeIdentity(string $provider, string $providerUserId, ProviderUser $oauthUser, Authenticatable $user): void
    {
        if (! $user instanceof Model) {
            return;
        }

        $accessToken = null;
        $refreshToken = null;
        $tokenExpiresAt = null;

        if (OAuthPlugin::get()->shouldStoreOAuthTokens()) {
            $tokenPayload = $this->oauthTokenPayload->fromProviderUser($oauthUser);
            $accessToken = $tokenPayload['access_token'];
            $refreshToken = $tokenPayload['refresh_token'];
            $tokenExpiresAt = $tokenPayload['token_expires_at'];
        }

        try {
            $this->oauthIdentities->link(
                Guardian::getCurrentOrDefaultFortress(),
                $user,
                $provider,
                $providerUserId,
                $oauthUser->getEmail(),
                $oauthUser->getName(),
                $oauthUser->getAvatar(),
                $accessToken,
                $refreshToken,
                $tokenExpiresAt,
            );
        } catch (QueryException $exception) {
            report($exception);

            throw OAuthException::identityAlreadyLinked();
        }
    }

    protected function generateUsername(ProviderUser $oauthUser, string $provider, string $providerUserId, string $modelClass, string $column = 'username'): string
    {
        $base = Str::lower((string) ($oauthUser->getNickname() ?: $oauthUser->getName() ?: Str::before((string) $oauthUser->getEmail(), '@')));
        // ASCII letters and numbers only: IdentifierKey::Username's `alpha_num` accepts them on signing in.
        $base = preg_replace('/[^a-z0-9]/', '', $base ?? '') ?: preg_replace('/[^a-z0-9]/', '', Str::lower($provider));
        $base = Str::limit($base, 16, '');

        $username = $this->finalizeUsernameCandidate($base.Str::lower(substr(sha1($providerUserId), 0, 6)), $modelClass, $column);

        if ($username !== null) {
            return $username;
        }

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $username = $this->finalizeUsernameCandidate($base.Str::lower(Str::random(6)), $modelClass, $column);

            if ($username !== null) {
                return $username;
            }
        }

        return Str::limit('user'.Str::lower(Str::random(16)), 20, '');
    }

    protected function finalizeUsernameCandidate(string $candidate, string $modelClass, string $column): ?string
    {
        $candidate = Str::limit($candidate, 20, '');

        return $modelClass::query()->where($column, $candidate)->exists() ? null : $candidate;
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

        // Anyone could have signed up with this e-mail and a password of their own, and would keep it after the link.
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
        $raw = method_exists($oauthUser, 'getRaw') ? (array) $oauthUser->getRaw() : [];

        if (OAuthPlugin::get()->getOAuthEmailVerifiedUsing() !== null || ! array_key_exists('verified', $raw)) {
            return;
        }

        logger()->warning(
            "Guardian did not link or create a user for the [{$provider}] account, because its e-mail is not verified. ".
            'The provider sent a [verified] claim, which Guardian does not trust on its own: if it means the e-mail is verified, '.
            'say so with the emailVerifiedUsing option of oauth().'
        );
    }
}
