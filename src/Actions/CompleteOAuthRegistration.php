<?php

namespace Datalogix\GuardianOAuth\Actions;

use Datalogix\Guardian\Actions\Concerns\HasRateLimiter;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Flow\LoginAttempt;
use Datalogix\Guardian\Support\Flow\PostAuthenticationFlow;
use Datalogix\Guardian\Support\Flow\PostAuthenticationFlowResult;
use Datalogix\GuardianOAuth\Actions\Concerns\CreatesOAuthUser;
use Datalogix\GuardianOAuth\Exceptions\OAuthException;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthIdentities;
use Datalogix\GuardianOAuth\Support\OAuth\UniqueIdentifier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Date;

class CompleteOAuthRegistration
{
    use CreatesOAuthUser;
    use HasRateLimiter;

    public function __construct(
        protected PostAuthenticationFlow $postAuthenticationFlow,
        protected OAuthIdentities $oauthIdentities,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function __invoke(array $data = [], bool $remember = false): PostAuthenticationFlowResult
    {
        $session = OAuthPlugin::get()->getPendingOAuthRegistrationSession();

        if (! $session) {
            throw OAuthException::registrationNotPending();
        }

        return $this->throttleAction(
            function () use ($session, $data, $remember): PostAuthenticationFlowResult {
                $typed = static::asksIdentifierFor($session);
                // Made up again when not typed: one made up on the callback may have been taken since.
                $identifier = $typed
                    ? ($data['identifier'] ?? null)
                    : $this->generateIdentifier($session['provider'], $session['provider_user_id'], $session['nickname'] ?? null, $session['name'], $session['email']);

                if (! $typed && $this->asksIdentifier($identifier)) {
                    throw OAuthException::unableToAuthenticate();
                }

                $user = $this->createOAuthUser(
                    $session['provider'],
                    $session['name'],
                    $session['email'],
                    $identifier,
                    (array) ($data['fields'] ?? []),
                    fn (Model $user) => $this->linkIdentity($user, $session),
                    (array) ($session['attributes'] ?? []),
                );

                $this->fireUserRegistered($user);

                OAuthPlugin::get()->clearPendingOAuthRegistration();

                return $this->postAuthenticationFlow->handle(new LoginAttempt($user, $remember, 'oauth_register', details: ['provider' => OAuthPlugin::get()->getOAuthProviderLabel($session['provider'])]));
            },
            fn (int $seconds): never => throw OAuthException::rateLimited($seconds),
            $session['provider_user_id'],
            OAuthPlugin::get()->getOAuthCompleteRegistrationFeature()->getMaxAttempts()
        );
    }

    /**
     * @param  array<string, mixed>  $session
     */
    protected function linkIdentity(Model $user, array $session): void
    {
        try {
            $this->oauthIdentities->link(
                Guardian::getCurrentOrDefaultFortress(),
                $user,
                $session['provider'],
                $session['provider_user_id'],
                $session['email'],
                $session['name'],
                $session['avatar'],
                $session['access_token'] ?? null,
                $session['refresh_token'] ?? null,
                isset($session['token_expires_at']) ? Date::parse($session['token_expires_at']) : null,
            );
        } catch (QueryException $exception) {
            report($exception);

            throw OAuthException::identityAlreadyLinked();
        }
    }

    /**
     * Whether the page asks for the identifier, besides the fields of `registrationField()`.
     *
     * @param  array<string, mixed>|null  $session
     */
    public static function asksIdentifierFor(?array $session = null): bool
    {
        $session ??= OAuthPlugin::get()->getPendingOAuthRegistrationSession();

        return (bool) ($session['asks_identifier'] ?? true);
    }

    /**
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        $identifierType = Guardian::getIdentifierType();
        $rules = Guardian::getRegistrationFieldRules();

        if (static::asksIdentifierFor()) {
            $rules = ['identifier' => [...$identifierType->rules(), new UniqueIdentifier($identifierType, Guardian::getUserModelClass())], ...$rules];
        }

        return $rules;
    }

    /**
     * The errors name the identifier as the form shows it, like "CPF", not by its key.
     *
     * @return array<string, string>
     */
    public static function validationAttributes(): array
    {
        return ['identifier' => Guardian::getIdentifierType()->label()];
    }
}
