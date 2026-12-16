<?php

namespace Datalogix\GuardianOAuth;

use BackedEnum;
use Closure;
use Datalogix\Guardian\AbstractPlugin;
use Datalogix\Guardian\Enums\Framework;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Database\UserAttributes;
use Datalogix\Guardian\Support\Flow\LoginAttempt;
use Datalogix\Guardian\Support\Session\SessionState;
use Datalogix\GuardianOAuth\Enums\OAuthEmailCollisionPolicy;
use Datalogix\GuardianOAuth\Exceptions\OAuthConfigurationException;
use Datalogix\GuardianOAuth\Features\OAuthCompleteRegistrationFeature;
use Datalogix\GuardianOAuth\Features\OAuthConnectionsFeature;
use Datalogix\GuardianOAuth\Features\OAuthFeature;
use Datalogix\GuardianOAuth\Framework\Inertia\Controllers\OAuthCompleteRegistrationController;
use Datalogix\GuardianOAuth\Framework\Inertia\Controllers\OAuthConnectionsController;
use Datalogix\GuardianOAuth\Framework\Livewire\Pages\OAuthCompleteRegistration;
use Datalogix\GuardianOAuth\Framework\Livewire\Pages\OAuthConnections;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthIdentities;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthTokens;
use Datalogix\GuardianOAuth\Support\OAuth\PendingOAuthLink;
use Datalogix\GuardianOAuth\Support\OAuth\PendingOAuthRegistrationManager;
use Datalogix\GuardianOAuth\Support\OAuth\PendingOAuthRegistrationStep;
use Datalogix\GuardianOAuth\Support\OAuth\ProviderName;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Logging in with the providers of Laravel Socialite, for a fortress: one instance each, made with `OAuthPlugin::make(...)`.
 */
class OAuthPlugin extends AbstractPlugin
{
    public const MAX_PROVIDER_LENGTH = 50;

    public const RETURN_TTL = 600;

    /**
     * By driver, the parameters asking the provider to authenticate the user again, sent when confirming the password:
     * the drivers of providers known to accept them. Google supports neither `prompt=login` nor `max_age`.
     *
     * @var array<string, array<string, string>>
     */
    public const REAUTHENTICATE_PARAMETERS = [
        'auth0' => ['prompt' => 'login', 'max_age' => '0'],
        'azure' => ['prompt' => 'login', 'max_age' => '0'],
        'facebook' => ['auth_type' => 'reauthenticate'],
        'keycloak' => ['prompt' => 'login', 'max_age' => '0'],
        'microsoft' => ['prompt' => 'login', 'max_age' => '0'],
        'okta' => ['prompt' => 'login', 'max_age' => '0'],
    ];

    /**
     * @var list<string>|null
     */
    protected ?array $oauthProviders = null;

    /**
     * @var array<string, array{scopes: array<int, string>, with: array<string, string>, driver: string, config: string|array<string, mixed>, label: ?string, reauthenticate: array<string, string>}>
     */
    protected array $oauthProviderOptions = [];

    protected ?bool $oauthCreateUserIfMissing = null;

    protected bool $oauthStoreTokens = false;

    protected OAuthEmailCollisionPolicy $oauthEmailCollisionPolicy = OAuthEmailCollisionPolicy::DenyWithError;

    protected int|false $oauthCompleteRegistrationExpireSeconds = 600;

    protected ?Closure $oauthEmailVerifiedUsing = null;

    protected ?Closure $oauthAllowUsing = null;

    protected ?Closure $oauthUserAttributesUsing = null;

    public function getId(): string
    {
        return 'oauth';
    }

    /**
     * While logging in with a provider is on.
     */
    public function isEnabled(): bool
    {
        return $this->getOAuthFeature()->isEnabled();
    }

    protected function setUp(Fortress $fortress): void
    {
        Guardian::registerPages(Framework::Livewire, [
            'oauth-connections' => OAuthConnections::class,
            'oauth-complete-registration' => OAuthCompleteRegistration::class,
        ]);
        Guardian::registerPages(Framework::Inertia, [
            'oauth-connections' => OAuthConnectionsController::class,
            'oauth-complete-registration' => OAuthCompleteRegistrationController::class,
        ], [
            'oauth-connections' => 'OAuthConnections',
            'oauth-complete-registration' => 'OAuthCompleteRegistration',
        ]);

        $fortress->features([OAuthFeature::class, OAuthCompleteRegistrationFeature::class, OAuthConnectionsFeature::class]);

        $this->getOAuthFeature()->configure();
        $this->getOAuthCompleteRegistrationFeature()->configure();

        $providers = fn (): array => $this->getOAuthFeature()->getProviderLinks();
        $confirmationProviders = fn (): array => $this->getOAuthFeature()->confirmationProvidersFor($this->fortress->auth()->user());
        // Rendered by the layout, which has no data of the page.
        // @phpstan-ignore argument.type (registered at runtime, under the namespace of Guardian's views)
        $buttons = fn (Closure $providers, string $separator): Closure => fn () => view('guardian::oauth-providers', [
            'providers' => $providers(),
            'separator' => __($separator),
        ])->render();

        $fortress
            // Completing the registration started by a social login is never required by logging in:
            // the callback sends there itself. It is a step for its response, and to be cleared.
            ->authenticationStep('oauth-registration', PendingOAuthRegistrationStep::class)
            // Before logging in: an identity linked meanwhile to another account fails the login.
            ->beforeLogin('oauth', function (LoginAttempt $login): void {
                if (isset($login->context['oauth_link']) && $login->user instanceof Model) {
                    app(PendingOAuthLink::class)->complete($this->fortress, $login->user, $login->context['oauth_link']);
                }
            })
            ->pageProps('login', 'oauth', fn (): array => ['oauthProviders' => $providers()])
            ->pageProps('register', 'oauth', fn (): array => ['oauthProviders' => $providers()])
            ->pageProps('confirm-password', 'oauth', fn (): array => ['oauthProviders' => $confirmationProviders()])
            ->slot('login.before', 'oauth', inertia: 'OAuthError')
            ->slot('login.after', 'oauth', livewire: $buttons($providers, 'Or continue with'), inertia: 'OAuthProviders')
            ->slot('register.after', 'oauth', livewire: $buttons($providers, 'Or register with'), inertia: 'OAuthProviders')
            ->slot('confirm-password.before', 'oauth', inertia: 'OAuthError')
            ->slot('confirm-password.after', 'oauth', livewire: $buttons($confirmationProviders, 'Or confirm with'), inertia: 'OAuthProviders')
            ->authenticatedPage('oauth-connections', 'Connected accounts', order: 50)
            ->migration(dirname(__DIR__).'/database/migrations/2026_01_01_000800_create_oauth_identities_table.php', fn (): bool => $this->isEnabled())
            // A provider the fortress no longer offers doesn't log anyone in.
            ->loginMethod('oauth', fn (Model $user): bool => $this->isEnabled()
                && array_intersect_key(app(OAuthIdentities::class)->linkedTo($this->fortress, $user), array_flip($this->getOAuthProviders())) !== [])
            ->createsUsersWhen('oauth', fn (): bool => $this->isEnabled() && $this->shouldCreateOAuthUserIfMissing())
            ->sendsEmailsWhen('oauth', fn (): bool => $this->isEnabled());
    }

    public function validate(Fortress $fortress): void
    {
        $oauth = $this->getOAuthFeature();

        if ($oauth->isEnabled()) {
            foreach ($this->getOAuthProviders() as $provider) {
                if (! $this->isOAuthProviderConfigured($provider)) {
                    $config = $this->getOAuthProviderOptions($provider)['config'];

                    throw OAuthConfigurationException::providerNotConfigured($fortress->getId(), $provider, is_string($config) ? $config : null);
                }
            }

            if ($this->getOAuthEmailCollisionPolicy() === OAuthEmailCollisionPolicy::RequireManualLink && ! $this->getOAuthConnectionsFeature()->isEnabled()) {
                throw OAuthConfigurationException::manualLinkNeedsConnections($fortress->getId());
            }
        }

        if ($this->getOAuthConnectionsFeature()->isEnabled()) {
            if (! $oauth->handlesAuthenticatedReturns()) {
                $action = $oauth->getRouteAction();

                throw OAuthConfigurationException::connectionsNeedGuardianController($fortress->getId(), is_string($action) ? $action : get_debug_type($action));
            }

            $fortress->ensurePasswordConfirmation('oauthConnections');
        }
    }

    public function getOAuthFeature(): OAuthFeature
    {
        return $this->fortress->getFeature(OAuthFeature::class);
    }

    public function getOAuthCompleteRegistrationFeature(): OAuthCompleteRegistrationFeature
    {
        return $this->fortress->getFeature(OAuthCompleteRegistrationFeature::class);
    }

    public function getOAuthConnectionsFeature(): OAuthConnectionsFeature
    {
        return $this->fortress->getFeature(OAuthConnectionsFeature::class);
    }

    public function getOAuthConnectionsUrl(): ?string
    {
        return $this->getOAuthConnectionsFeature()->getUrl();
    }

    /**
     * Only what is passed changes: calling it again keeps the rest. `oauthConnections` adds the page where the
     * logged-in user links and unlinks the providers, which asks for the password to be confirmed first;
     * the options prefixed by `oauthConnections` configure it, and turn it on too.
     *
     * @param  string|Closure|array<int, string>|false|null  $oauthRouteAction
     * @param  list<string>|null  $oauthCompleteRegistrationAliases
     * @param  string|Closure|array<int, string>|false|null  $oauthConnectionsRouteAction
     * @param  list<string>|null  $oauthConnectionsAliases
     * @param  array<int|string, mixed>|null  $providers
     */
    public function configure(
        ?bool $oauth = null,
        string|Closure|array|false|null $oauthRouteAction = null,
        ?string $oauthRouteSlug = null,
        ?string $oauthRouteName = null,
        string|Closure|null $oauthResponse = null,
        int|false|null $oauthMaxAttempts = null,
        ?string $oauthCompleteRegistrationRouteSlug = null,
        ?string $oauthCompleteRegistrationRouteName = null,
        string|Closure|null $oauthCompleteRegistrationResponse = null,
        int|false|null $oauthCompleteRegistrationMaxAttempts = null,
        BackedEnum|string|null $oauthCompleteRegistrationLayout = null,
        ?array $oauthCompleteRegistrationAliases = null,
        ?bool $oauthConnections = null,
        string|Closure|array|false|null $oauthConnectionsRouteAction = null,
        ?string $oauthConnectionsRouteSlug = null,
        ?string $oauthConnectionsRouteName = null,
        string|Closure|null $oauthConnectionsResponse = null,
        int|false|null $oauthConnectionsMaxAttempts = null,
        BackedEnum|string|null $oauthConnectionsLayout = null,
        ?array $oauthConnectionsAliases = null,
        ?array $providers = null,
        OAuthEmailCollisionPolicy|string|null $emailCollisionPolicy = null,
        ?Closure $emailVerifiedUsing = null,
        ?Closure $allowUsing = null,
        ?Closure $userAttributesUsing = null,
        ?bool $createUserIfMissing = null,
        ?bool $storeTokens = null,
        int|false|null $oauthCompleteRegistrationExpireSeconds = null,
    ): static {
        // Only redirects taking `{provider}`, without a layout or aliases: the page users may see is the one completing the registration.
        $this->configureFeature($this->getOAuthFeature(), $oauth, $oauthRouteAction, $oauthRouteSlug, $oauthRouteName, $oauthResponse, $oauthMaxAttempts);
        // Part of logging in with a provider: it follows the `oauth` routes, with no toggle of its own.
        $this->configureFeature($this->getOAuthCompleteRegistrationFeature(), null, null, $oauthCompleteRegistrationRouteSlug, $oauthCompleteRegistrationRouteName, $oauthCompleteRegistrationResponse, $oauthCompleteRegistrationMaxAttempts, $oauthCompleteRegistrationLayout, $oauthCompleteRegistrationAliases);
        $this->configureFeature($this->getOAuthConnectionsFeature(), $oauthConnections, $oauthConnectionsRouteAction, $oauthConnectionsRouteSlug, $oauthConnectionsRouteName, $oauthConnectionsResponse, $oauthConnectionsMaxAttempts, $oauthConnectionsLayout, $oauthConnectionsAliases);

        if (($normalizedProviders = $this->normalizeOAuthProviders($providers)) !== null) {
            $this->oauthProviders = array_keys($normalizedProviders);
            $this->oauthProviderOptions = $normalizedProviders;
        }

        $this->oauthEmailCollisionPolicy = is_string($emailCollisionPolicy)
            ? OAuthEmailCollisionPolicy::tryFrom($emailCollisionPolicy) ?? throw OAuthConfigurationException::unknownEmailCollisionPolicy($this->fortress->getId(), $emailCollisionPolicy)
            : ($emailCollisionPolicy ?? $this->oauthEmailCollisionPolicy);
        $this->oauthEmailVerifiedUsing = $emailVerifiedUsing ?? $this->oauthEmailVerifiedUsing;
        $this->oauthAllowUsing = $allowUsing ?? $this->oauthAllowUsing;
        $this->oauthUserAttributesUsing = $userAttributesUsing ?? $this->oauthUserAttributesUsing;
        $this->oauthCreateUserIfMissing = $createUserIfMissing ?? $this->oauthCreateUserIfMissing;
        $this->oauthStoreTokens = $storeTokens ?? $this->oauthStoreTokens;
        $this->oauthCompleteRegistrationExpireSeconds = $oauthCompleteRegistrationExpireSeconds ?? $this->oauthCompleteRegistrationExpireSeconds;

        return $this;
    }

    /**
     * @return list<string>
     */
    public function getOAuthProviders(): array
    {
        return $this->oauthProviders ?? [];
    }

    /**
     * The options of a provider given as `'google' => ['scopes' => [...], 'with' => [...]]`: sent on its redirect,
     * and for a name of its own, the Socialite `driver` it uses, its `config` (`services.{name}` by default) and `label`;
     * `reauthenticate` is added to `with` on the redirect of a password confirmation.
     *
     * @return array{scopes: array<int, string>, with: array<string, string>, driver: string, config: string|array<string, mixed>, label: ?string, reauthenticate: array<string, string>}
     */
    public function getOAuthProviderOptions(string $provider): array
    {
        $provider = $this->normalizeOAuthProvider($provider);

        return $this->oauthProviderOptions[$provider] ?? $this->normalizeOAuthProviderOptions($provider, []);
    }

    /**
     * @return array<string, mixed>
     */
    public function getOAuthProviderConfig(string $provider): array
    {
        $config = $this->getOAuthProviderOptions($provider)['config'];

        return (array) (is_string($config) ? config($config) : $config);
    }

    /**
     * Whether its config has the credentials: a client id, and a secret or, for drivers like Apple's that
     * make the secret with it, a private key.
     */
    public function isOAuthProviderConfigured(string $provider): bool
    {
        $config = $this->getOAuthProviderConfig($provider);

        return filled($config['client_id'] ?? $config['key'] ?? null)
            && filled($config['client_secret'] ?? $config['secret'] ?? $config['private_key'] ?? null);
    }

    /**
     * As users know it: its `label`, or the name of its driver.
     */
    public function getOAuthProviderLabel(string $provider): string
    {
        $options = $this->getOAuthProviderOptions($provider);

        return $options['label'] ?? ProviderName::of($options['driver']);
    }

    /**
     * @param  array<int|string, mixed>|null  $providers
     * @return array<string, array{scopes: array<int, string>, with: array<string, string>, driver: string, config: string|array<string, mixed>, label: ?string, reauthenticate: array<string, string>}>|null
     */
    protected function normalizeOAuthProviders(?array $providers): ?array
    {
        if ($providers === null) {
            return null;
        }

        $normalizedProviders = [];

        foreach ($providers as $index => $provider) {
            [$provider, $options] = is_string($index) ? [$index, $provider] : [$provider, []];

            if (! is_string($provider) || blank($provider)) {
                throw new InvalidArgumentException(
                    "OAuth providers must be a non-empty array of strings. Invalid value at index [{$index}]."
                );
            }

            $normalizedProvider = $this->normalizeOAuthProvider($provider);

            if (strlen($normalizedProvider) > static::MAX_PROVIDER_LENGTH) {
                throw new InvalidArgumentException(
                    "OAuth provider [{$normalizedProvider}] is longer than ".static::MAX_PROVIDER_LENGTH.' characters.'
                );
            }

            $normalizedProviders[$normalizedProvider] = $this->normalizeOAuthProviderOptions($normalizedProvider, $options);
        }

        return $normalizedProviders;
    }

    /**
     * @return array{scopes: array<int, string>, with: array<string, string>, driver: string, config: string|array<string, mixed>, label: ?string, reauthenticate: array<string, string>}
     */
    protected function normalizeOAuthProviderOptions(string $provider, mixed $options): array
    {
        if (! is_array($options) || array_diff(array_keys($options), ['scopes', 'with', 'driver', 'config', 'label', 'reauthenticate']) !== []) {
            throw new InvalidArgumentException("The options of the OAuth provider [{$provider}] must be an array with [scopes], [with], [driver], [config], [label] and [reauthenticate].");
        }

        $driver = $options['driver'] ?? $provider;
        $config = $options['config'] ?? "services.{$provider}";
        $label = $options['label'] ?? null;

        if (! is_string($driver) || blank($driver)) {
            throw new InvalidArgumentException("The [driver] of the OAuth provider [{$provider}] must be the name of a Socialite driver.");
        }

        if (! is_array($config) && (! is_string($config) || blank($config))) {
            throw new InvalidArgumentException("The [config] of the OAuth provider [{$provider}] must be a configuration key or an array.");
        }

        if ($label !== null && (! is_string($label) || blank($label))) {
            throw new InvalidArgumentException("The [label] of the OAuth provider [{$provider}] must be a string.");
        }

        $scopes = $options['scopes'] ?? [];
        $with = $options['with'] ?? [];
        $reauthenticate = $options['reauthenticate'] ?? static::REAUTHENTICATE_PARAMETERS[$driver] ?? [];

        if (! is_array($scopes) || ! array_is_list($scopes) || array_filter($scopes, fn ($scope): bool => ! is_string($scope) || blank($scope)) !== []) {
            throw new InvalidArgumentException("The [scopes] of the OAuth provider [{$provider}] must be a list of strings.");
        }

        if (! is_array($with) || array_filter(array_keys($with), is_int(...)) !== []) {
            throw new InvalidArgumentException("The [with] of the OAuth provider [{$provider}] must be an array of parameters by name.");
        }

        if (! is_array($reauthenticate) || array_filter(array_keys($reauthenticate), is_int(...)) !== []) {
            throw new InvalidArgumentException("The [reauthenticate] of the OAuth provider [{$provider}] must be an array of parameters by name.");
        }

        return ['scopes' => $scopes, 'with' => $with, 'driver' => $driver, 'config' => $config, 'label' => $label, 'reauthenticate' => $reauthenticate];
    }

    public function hasOAuthProvider(string $provider): bool
    {
        return in_array($this->normalizeOAuthProvider($provider), $this->getOAuthProviders(), true);
    }

    public function normalizeOAuthProvider(string $provider): string
    {
        return Str::of($provider)->lower()->trim()->toString();
    }

    /**
     * Follows registration unless chosen: a fortress closed to registration, like one whose accounts the application makes,
     * must not let anyone with a provider account in.
     */
    public function shouldCreateOAuthUserIfMissing(): bool
    {
        return $this->oauthCreateUserIfMissing ?? $this->fortress->getRegisterFeature()->isEnabled();
    }

    public function shouldStoreOAuthTokens(): bool
    {
        return $this->oauthStoreTokens;
    }

    public function getOAuthEmailCollisionPolicy(): OAuthEmailCollisionPolicy
    {
        return $this->oauthEmailCollisionPolicy;
    }

    public function getOAuthEmailVerifiedUsing(): ?Closure
    {
        return $this->oauthEmailVerifiedUsing;
    }

    public function getOAuthAllowUsing(): ?Closure
    {
        return $this->oauthAllowUsing;
    }

    public function getOAuthUserAttributesUsing(): ?Closure
    {
        return $this->oauthUserAttributesUsing;
    }

    /**
     * The access token kept for the user (`storeTokens`), renewed with its refresh token when it expired.
     * Null without one, or when the provider refused to renew it: the user then links the provider again.
     */
    public function getOAuthAccessToken(Model $user, string $provider): ?string
    {
        return app(OAuthTokens::class)->accessToken($this->fortress, $user, $this->normalizeOAuthProvider($provider));
    }

    /**
     * New users complete it on its page: typing their identifier when `asksIdentifier`, made up otherwise from the
     * `nickname`, `name` or `email`, and the fields of `registrationField()`.
     *
     * @param  array<array-key, mixed>  $attributes  Those of `userAttributesUsing`.
     */
    public function startPendingOAuthRegistration(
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
        $this->oauthPendingRegistrationManager()->start($this->fortress,
            $provider,
            $providerUserId,
            $email,
            $name,
            $avatar,
            $accessToken,
            $refreshToken,
            $tokenExpiresAt,
            $nickname,
            $asksIdentifier,
            $attributes,
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getPendingOAuthRegistrationSession(): ?array
    {
        return $this->oauthPendingRegistrationManager()->get($this->fortress);
    }

    public function hasPendingOAuthRegistration(): bool
    {
        return filled($this->getPendingOAuthRegistrationSession());
    }

    public function clearPendingOAuthRegistration(): void
    {
        $this->oauthPendingRegistrationManager()->clear($this->fortress);
    }

    public function getPendingOAuthRegistrationSessionKey(): string
    {
        return $this->oauthSessionKey('pending-registration');
    }

    public function getOAuthCompleteRegistrationExpireSeconds(): int|false
    {
        return $this->oauthCompleteRegistrationExpireSeconds;
    }

    /**
     * A logged-in user sent to the provider, to link it (`link`) or to confirm who they are (`confirm`).
     */
    public function startPendingOAuthReturn(string $purpose, Model $user, string $provider): void
    {
        app(SessionState::class)->start($this->oauthSessionKey('return'), [
            'purpose' => $purpose,
            'provider' => $provider,
            'user_id' => UserAttributes::keyOf($user),
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function pullPendingOAuthReturn(string $purpose): ?array
    {
        $state = $this->getPendingOAuthReturn();

        app(SessionState::class)->forget($this->oauthSessionKey('return'));

        return ($state['purpose'] ?? null) === $purpose ? $state : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getPendingOAuthReturn(): ?array
    {
        return app(SessionState::class)->getUnexpired($this->oauthSessionKey('return'), static::RETURN_TTL);
    }

    protected function oauthSessionKey(string $suffix): string
    {
        return "guardian.{$this->fortress->getId()}.oauth.{$suffix}";
    }

    protected function oauthPendingRegistrationManager(): PendingOAuthRegistrationManager
    {
        return app(PendingOAuthRegistrationManager::class);
    }
}
