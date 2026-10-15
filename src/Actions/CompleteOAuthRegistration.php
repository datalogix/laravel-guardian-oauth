<?php

namespace Datalogix\GuardianOAuth\Actions;

use Datalogix\Guardian\Actions\Concerns\CreatesAuthenticatableUser;
use Datalogix\Guardian\Actions\Concerns\HasModelColumns;
use Datalogix\Guardian\Actions\Concerns\HasRateLimiter;
use Datalogix\Guardian\Actions\Contracts\HasValidationRules;
use Datalogix\Guardian\Enums\IdentifierKey;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\AuthenticationFlowResult;
use Datalogix\Guardian\Support\PostAuthenticationFlow;
use Datalogix\Guardian\Support\UserAttributes;
use Datalogix\GuardianOAuth\Exceptions\OAuthException;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthIdentities;
use Datalogix\GuardianOAuth\Support\OAuth\ProviderName;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class CompleteOAuthRegistration implements HasValidationRules
{
    use CreatesAuthenticatableUser;
    use HasModelColumns;
    use HasRateLimiter;

    public function __construct(
        protected PostAuthenticationFlow $postAuthenticationFlow,
        protected OAuthIdentities $oauthIdentities,
    ) {}

    public function __invoke(array $data = [], bool $remember = false): AuthenticationFlowResult
    {
        $session = OAuthPlugin::get()->getPendingOAuthRegistrationSession();

        if (! $session) {
            throw OAuthException::registrationNotPending();
        }

        return $this->throttleAction(
            function () use ($session, $data, $remember) {
                $modelClass = Guardian::authModelClass();
                $identifierKey = Guardian::getIdentifierKey();

                $attributes = [
                    'name' => $session['name'] ?: ProviderName::of($session['provider']).' User',
                    'email' => IdentifierKey::Email->normalize($session['email']),
                    UserAttributes::passwordColumn($modelClass) => Hash::make(Str::random(64)),
                    $identifierKey->value => $identifierKey->normalize($data['login'] ?? null),
                ];

                $guardianAttributes = $this->hasEmailVerifiedColumn($modelClass) ? ['email_verified_at' => now()] : [];

                $user = Guardian::wrapInDatabaseTransaction(function () use ($modelClass, $attributes, $guardianAttributes, $session) {
                    $user = $this->createAuthenticatableUser(
                        $modelClass,
                        $attributes,
                        OAuthException::cannotAccess(...),
                        // Signed up meanwhile with the e-mail of the provider: like OAuthCallback, said as such.
                        fn () => $modelClass::query()->where('email', $attributes['email'])->exists()
                            ? OAuthException::emailAlreadyExists()
                            : OAuthException::unableToAuthenticate(),
                        OAuthException::unableToAuthenticate(...),
                        guardianAttributes: $guardianAttributes,
                    );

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
                            isset($session['token_expires_at']) ? Carbon::parse($session['token_expires_at']) : null,
                        );
                    } catch (QueryException $exception) {
                        report($exception);

                        throw OAuthException::identityAlreadyLinked();
                    }

                    return $user;
                });

                $this->fireUserRegistered($user);

                OAuthPlugin::get()->clearPendingOAuthRegistration();

                return $this->postAuthenticationFlow->handle($user, $remember, 'oauth_sign_up', details: ['provider' => ProviderName::of($session['provider'])]);
            },
            fn (int $seconds) => throw OAuthException::rateLimited($seconds),
            $session['provider_user_id'],
            OAuthPlugin::get()->getOAuthCompleteRegistrationFeature()->getMaxAttempts()
        );
    }

    public static function rules(): array
    {
        $identifierKey = Guardian::getIdentifierKey();

        return [
            'login' => $identifierKey->rules([$identifierKey->unique(Guardian::authModelClass())]),
        ];
    }
}
