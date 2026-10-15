<?php

namespace Datalogix\GuardianOAuth;

use Datalogix\Guardian\Events\ForgettingUserData;
use Datalogix\Guardian\Framework\Inertia\InertiaAdapter;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\EventTypes;
use Datalogix\GuardianOAuth\Enums\OAuthAccountEvent;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthIdentities;
use Datalogix\GuardianPluginKit\Events\CollectingUserData;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class OAuthServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/guardian-oauth.php', 'guardian-oauth');

        $this->app->scoped(OAuthIdentities::class);

        $this->callAfterResolving(EventTypes::class, fn (EventTypes $types) => $types
            ->addAccountEvents(OAuthAccountEvent::class)
            ->addSignInMethod('oauth', fn (array $details) => __('Signed in with :provider', ['provider' => $details['provider'] ?? '']))
            ->addSignInMethod('oauth_sign_up', fn (array $details) => __('Signed up with :provider', ['provider' => $details['provider'] ?? ''])));
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/guardian-oauth.php' => config_path('guardian-oauth.php'),
        ], 'guardian-oauth-config');

        // The tags of Guardian: publishing its migrations, views or pages publishes those of the plugin too.
        $this->publishesMigrations([
            __DIR__.'/../database/migrations' => database_path('migrations'),
        ], 'guardian-migrations');

        $this->loadViewsFrom(__DIR__.'/../resources/views', 'guardian');
        $this->publishes([
            __DIR__.'/../resources/views' => $this->app->resourcePath('views/vendor/guardian'),
        ], 'guardian-views');

        $pages = $this->app->resourcePath('js/pages/'.InertiaAdapter::DEFAULT_PREFIX);
        $this->publishes([__DIR__.'/../resources/js/vue' => $pages], 'guardian-inertia-vue');
        $this->publishes([__DIR__.'/../resources/js/react' => $pages], 'guardian-inertia-react');

        // Like Guardian's: its own folder, as the files of both would have the same names.
        $this->loadJsonTranslationsFrom(__DIR__.'/../resources/lang');
        $this->loadJsonTranslationsFrom($this->app->langPath('vendor/guardian-oauth'));
        $this->publishes([
            __DIR__.'/../resources/lang' => $this->app->langPath('vendor/guardian-oauth'),
        ], 'guardian-oauth-lang');
        Guardian::registerPageLines(__DIR__.'/../resources/lines.json');

        // Rolling back finds it even once no fortress uses the plugin; the fortresses that do load it otherwise.
        if ((config('guardian.migrations') ?? true) && $this->app->runningConsoleCommand('migrate:rollback', 'migrate:reset', 'migrate:status')) {
            $this->loadMigrationsFrom([__DIR__.'/../database/migrations/2026_01_01_000002_create_oauth_identities_table.php']);
        }

        Event::listen(CollectingUserData::class, fn (CollectingUserData $event) => $event->add(
            'connected_accounts',
            app(OAuthIdentities::class)->linkedTo($event->fortress, $event->user),
        ));

        Event::listen(ForgettingUserData::class, function (ForgettingUserData $event) {
            if ($event->secretsOnly) {
                app(OAuthIdentities::class)->forgetTokens($event->user);

                return;
            }

            app(OAuthIdentities::class)->forget($event->user);
        });
    }
}
