<?php

namespace Datalogix\GuardianOAuth;

use BackedEnum;
use Closure;
use Datalogix\Guardian\Enums\Framework;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Framework\Inertia\InertiaAdapter;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\SignIn;
use Datalogix\GuardianOAuth\Enums\OAuthEmailCollisionPolicy;
use Datalogix\GuardianOAuth\Exceptions\OAuthConfigurationException;
use Datalogix\GuardianOAuth\Exceptions\OAuthProviderNotConfiguredException;
use Datalogix\GuardianOAuth\Features\OAuthCompleteRegistrationFeature;
use Datalogix\GuardianOAuth\Features\OAuthConnectionsFeature;
use Datalogix\GuardianOAuth\Features\OAuthFeature;
use Datalogix\GuardianOAuth\Framework\Inertia\Controllers\OAuthCompleteRegistrationController;
use Datalogix\GuardianOAuth\Framework\Inertia\Controllers\OAuthConnectionsController;
use Datalogix\GuardianOAuth\Framework\Livewire\Pages\OAuthCompleteRegistration;
use Datalogix\GuardianOAuth\Framework\Livewire\Pages\OAuthConnections;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthPendingRegistrationManager;
use Datalogix\GuardianOAuth\Support\OAuth\PendingOAuthLink;
use Datalogix\GuardianOAuth\Support\OAuth\PendingOAuthRegistrationStep;
use Datalogix\GuardianPluginKit\AbstractPlugin;
use Datalogix\GuardianPluginKit\Exceptions\PasswordConfirmationConfigurationException;
use Datalogix\GuardianPluginKit\Support\SessionState;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Laravel\Socialite\Facades\Socialite;

/**
 * Signing in with the providers of Laravel Socialite, for a fortress: one instance each, made with `OAuthPlugin::make(...)`.
 */
class OAuthPlugin extends AbstractPlugin
{
    public const MAX_PROVIDER_LENGTH = 50;

    public const RETURN_TTL = 600;

    protected Fortress $fortress;

    /**
     * @var array<string, mixed>
     */
    protected array $options;

    protected ?array $oauthProviders = null;

    protected ?bool $oauthCreateUserIfMissing = null;

    protected bool $oauthStoreTokens = false;

    protected OAuthEmailCollisionPolicy $oauthEmailCollisionPolicy = OAuthEmailCollisionPolicy::DenyWithError;

    protected int|false $oauthCompleteRegistrationExpireSeconds = 600;

    protected ?Closure $oauthEmailVerifiedUsing = null;

    /**
     * Takes what `configure()` takes.
     */
    public function __construct(

        string|Closure|array|false|null $routeAction = null,
        ?string $routeSlug = null,
        ?string $routeName = null,
        string|Closure|null $response = null,
        int|false|null $maxAttempts = null,
        ?string $completeRegistrationRouteSlug = null,
        ?string $completeRegistrationRouteName = null,
        string|Closure|null $completeRegistrationResponse = null,
        int|false|null $completeRegistrationMaxAttempts = null,
        BackedEnum|string|null $completeRegistrationLayout = null,
        ?array $providers = null,
        OAuthEmailCollisionPolicy|string|null $emailCollisionPolicy = null,
        ?Closure $emailVerifiedUsing = null,
        ?bool $createUserIfMissing = null,
        ?bool $storeTokens = null,
        int|false|null $completeRegistrationExpireSeconds = null,
        ?bool $connections = null,
        string|Closure|array|false|null $connectionsRouteAction = null,
        ?string $connectionsRouteSlug = null,
        ?string $connectionsRouteName = null,
        string|Closure|null $connectionsResponse = null,
        int|false|null $connectionsMaxAttempts = null,
        BackedEnum|string|null $connectionsLayout = null,
    ) {
        $this->options = array_filter(get_defined_vars(), fn ($value) => $value !== null);
    }

    public function getId(): string
    {
        return 'oauth';
    }

    public static function for(Fortress $fortress): static
    {
        return $fortress->getPlugin(static::class);
    }

    /**
     * Whether the fortress has the plugin, with signing in with a provider on.
     */
    public static function enabledFor(Fortress $fortress): bool
    {
        return $fortress->hasPlugin(static::class) && static::for($fortress)->getOAuthFeature()->hasFeature();
    }

    public function register(Fortress $fortress): void
    {
        $this->fortress = $fortress;

        Guardian::registerPages(Framework::Livewire, [
            'oauth-connections' => OAuthConnections::class,
            'oauth-complete-registration' => OAuthCompleteRegistration::class,
        ]);
        Guardian::registerPages(Framework::Inertia, [
            'oauth-connections' => OAuthConnectionsController::class,
            'oauth-complete-registration' => OAuthCompleteRegistrationController::class,
        ]);
        InertiaAdapter::nameComponents([
            'oauth-connections' => 'OAuthConnections',
            'oauth-complete-registration' => 'OAuthCompleteRegistration',
        ]);

        $fortress->features([OAuthFeature::class, OAuthCompleteRegistrationFeature::class, OAuthConnectionsFeature::class]);

        $this->configure(...$this->options);

        $providers = fn () => $this->getOAuthFeature()->getProviderLinks();
        $confirmationProviders = fn () => $this->getOAuthFeature()->confirmationProvidersFor($this->fortress->auth()->user());
        // Rendered by the layout, which has no data of the page.
        $buttons = fn (Closure $providers, string $separator) => fn () => view('guardian::oauth-providers', [
            'providers' => $providers(),
            'separator' => __($separator),
        ])->render();

        $fortress
            // Completing the registration started by a social sign-in is never required by signing in:
            // the callback sends there itself. It is a step for its response, and to be cleared.
            ->authenticationStep('oauth-registration', PendingOAuthRegistrationStep::class)
            // Before signing in: an identity linked meanwhile to another account fails the sign-in.
            ->beforeSignIn(function (SignIn $signIn) {
                if (isset($signIn->context['oauth_link']) && $signIn->user instanceof Model) {
                    app(PendingOAuthLink::class)->complete($this->fortress, $signIn->user, $signIn->context['oauth_link']);
                }
            })
            ->pageProps('login', fn () => ['oauthProviders' => $providers()])
            ->pageProps('sign-up', fn () => ['oauthProviders' => $providers()])
            ->pageProps('confirm-password', fn () => ['oauthProviders' => $confirmationProviders()])
            ->slot('login.before', inertia: 'OAuthError')
            ->slot('login.after', livewire: $buttons($providers, 'Or continue with'), inertia: 'OAuthProviders')
            ->slot('sign-up.after', livewire: $buttons($providers, 'Or sign up with'), inertia: 'OAuthProviders')
            ->slot('confirm-password.before', inertia: 'OAuthError')
            ->slot('confirm-password.after', livewire: $buttons($confirmationProviders, 'Or confirm with'), inertia: 'OAuthProviders')
            ->signedInPage('oauth-connections', 'Connected accounts', order: 50)
            ->migration(
                dirname(__DIR__).'/database/migrations/2026_01_01_000002_create_oauth_identities_table.php',
                fn () => $this->getOAuthFeature()->hasFeature(),
            )
            ->createsUsersWhen('oauth', fn () => $this->getOAuthFeature()->hasFeature() && $this->shouldCreateOAuthUserIfMissing())
            ->sendsEmailsWhen('oauth', fn () => $this->getOAuthFeature()->hasFeature());
    }

    public function validate(Fortress $fortress): void
    {
        $oauth = $this->getOAuthFeature();

        if ($oauth->hasFeature() && ! $this->socialiteIsInstalled()) {
            throw OAuthConfigurationException::socialiteNotInstalled($fortress->getId());
        }

        if ($oauth->hasFeature()) {
            foreach ($this->getOAuthProviders() as $provider) {
                $hasId = config("services.{$provider}.client_id") || config("services.{$provider}.key");
                $hasSecret = config("services.{$provider}.client_secret") || config("services.{$provider}.secret");

                if (! $hasId || ! $hasSecret) {
                    throw OAuthProviderNotConfiguredException::make($fortress->getId(), $provider);
                }
            }
        }

        if ($this->getOAuthConnectionsFeature()->hasFeature()) {
            if (! $oauth->handlesSignedInReturns()) {
                $action = $oauth->getRouteAction();

                throw OAuthConfigurationException::connectionsNeedGuardianController($fortress->getId(), is_string($action) ? $action : get_debug_type($action));
            }

            if (! $fortress->getPasswordConfirmationFeature()->hasFeature()) {
                throw PasswordConfirmationConfigurationException::missing($fortress->getId(), 'oauthConnections');
            }
        }
    }

    protected function socialiteIsInstalled(): bool
    {
        return class_exists(Socialite::class);
    }

    public function getFortress(): Fortress
    {
        return $this->fortress;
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

    public function oauthConnectionsUrl(): ?string
    {
        return $this->getOAuthConnectionsFeature()->getUrl();
    }

    /**
     * Only what is passed changes: calling it again keeps the rest. `connections` adds the page where the
     * signed-in user links and unlinks the providers, which asks for the password to be confirmed first;
     * the options prefixed by `connections` configure it, and turn it on too.
     */
    public function configure(
        string|Closure|array|false|null $routeAction = null,
        ?string $routeSlug = null,
        ?string $routeName = null,
        string|Closure|null $response = null,
        int|false|null $maxAttempts = null,
        ?string $completeRegistrationRouteSlug = null,
        ?string $completeRegistrationRouteName = null,
        string|Closure|null $completeRegistrationResponse = null,
        int|false|null $completeRegistrationMaxAttempts = null,
        BackedEnum|string|null $completeRegistrationLayout = null,
        ?array $providers = null,
        OAuthEmailCollisionPolicy|string|null $emailCollisionPolicy = null,
        ?Closure $emailVerifiedUsing = null,
        ?bool $createUserIfMissing = null,
        ?bool $storeTokens = null,
        int|false|null $completeRegistrationExpireSeconds = null,
        ?bool $connections = null,
        string|Closure|array|false|null $connectionsRouteAction = null,
        ?string $connectionsRouteSlug = null,
        ?string $connectionsRouteName = null,
        string|Closure|null $connectionsResponse = null,
        int|false|null $connectionsMaxAttempts = null,
        BackedEnum|string|null $connectionsLayout = null,
    ): static {
        // Only redirects: the page users may see is the one completing the registration.
        $this->getOAuthFeature()->configure(
            $routeAction,
            $routeSlug,
            $routeName,
            $response,
            $maxAttempts,
            null,
        );

        $this->getOAuthCompleteRegistrationFeature()->configure(
            null,
            $completeRegistrationRouteSlug,
            $completeRegistrationRouteName,
            $completeRegistrationResponse,
            $completeRegistrationMaxAttempts,
            $completeRegistrationLayout,
        );

        $connectionsOptions = [$connectionsRouteAction, $connectionsRouteSlug, $connectionsRouteName, $connectionsResponse, $connectionsMaxAttempts, $connectionsLayout];

        if ($connections === false) {
            $connectionsOptions[0] = false;
        }

        if ($connections !== null || array_filter($connectionsOptions, fn ($option) => $option !== null) !== []) {
            $this->getOAuthConnectionsFeature()->configure(...$connectionsOptions);
        }

        $this->oauthProviders = $this->normalizeOAuthProviders($providers) ?? $this->oauthProviders;
        $this->oauthEmailCollisionPolicy = is_string($emailCollisionPolicy)
            ? OAuthEmailCollisionPolicy::tryFrom($emailCollisionPolicy) ?? throw OAuthConfigurationException::unknownEmailCollisionPolicy($this->fortress->getId(), $emailCollisionPolicy)
            : ($emailCollisionPolicy ?? $this->oauthEmailCollisionPolicy);
        $this->oauthEmailVerifiedUsing = $emailVerifiedUsing ?? $this->oauthEmailVerifiedUsing;
        $this->oauthCreateUserIfMissing = $createUserIfMissing ?? $this->oauthCreateUserIfMissing;
        $this->oauthStoreTokens = $storeTokens ?? $this->oauthStoreTokens;
        $this->oauthCompleteRegistrationExpireSeconds = $completeRegistrationExpireSeconds ?? $this->oauthCompleteRegistrationExpireSeconds;

        return $this;
    }

    public function getOAuthProviders(): array
    {
        return $this->oauthProviders ?? [];
    }

    protected function normalizeOAuthProviders(?array $providers): ?array
    {
        if ($providers === null) {
            return null;
        }

        $normalizedProviders = [];

        foreach ($providers as $index => $provider) {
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

            $normalizedProviders[] = $normalizedProvider;
        }

        return array_values(array_unique($normalizedProviders));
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
     * Follows sign-up unless chosen: a fortress closed to sign-ups, like one whose accounts the application makes,
     * must not let anyone with a provider account in.
     */
    public function shouldCreateOAuthUserIfMissing(): bool
    {
        return $this->oauthCreateUserIfMissing ?? $this->fortress->getSignUpFeature()->hasFeature();
    }

    public function shouldStoreOAuthTokens(): bool
    {
        return (bool) $this->oauthStoreTokens;
    }

    public function getOAuthEmailCollisionPolicy(): OAuthEmailCollisionPolicy
    {
        return $this->oauthEmailCollisionPolicy;
    }

    public function getOAuthEmailVerifiedUsing(): ?Closure
    {
        return $this->oauthEmailVerifiedUsing;
    }

    public function startPendingOAuthRegistration(
        string $provider,
        string $providerUserId,
        ?string $email,
        ?string $name,
        ?string $avatar,
        ?string $accessToken = null,
        ?string $refreshToken = null,
        ?\DateTimeInterface $tokenExpiresAt = null,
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
        );
    }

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

    public function getOAuthPendingRegistrationSessionKey(): string
    {
        return $this->oauthSessionKey('pending-registration');
    }

    public function getOAuthCompleteRegistrationExpireSeconds(): int|false
    {
        return $this->oauthCompleteRegistrationExpireSeconds;
    }

    /**
     * A signed-in user sent to the provider, to link it (`link`) or to confirm who they are (`confirm`).
     */
    public function startPendingOAuthReturn(string $purpose, Model $user, string $provider): void
    {
        app(SessionState::class)->put($this->oauthSessionKey('return'), [
            'purpose' => $purpose,
            'provider' => $provider,
            'user_id' => $user->getAuthIdentifier(),
            'started_at' => now()->timestamp,
        ]);
    }

    public function pullPendingOAuthReturn(string $purpose): ?array
    {
        $state = $this->getPendingOAuthReturn();

        app(SessionState::class)->forget($this->oauthSessionKey('return'));

        return ($state['purpose'] ?? null) === $purpose ? $state : null;
    }

    public function getPendingOAuthReturn(): ?array
    {
        return app(SessionState::class)->getValid($this->oauthSessionKey('return'), static::RETURN_TTL);
    }

    protected function oauthSessionKey(string $suffix): string
    {
        return "guardian.{$this->fortress->getId()}.oauth.{$suffix}";
    }

    protected function oauthPendingRegistrationManager(): OAuthPendingRegistrationManager
    {
        return app(OAuthPendingRegistrationManager::class);
    }
}
