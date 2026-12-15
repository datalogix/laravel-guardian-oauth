<?php

namespace Datalogix\GuardianOAuth;

use Datalogix\Guardian\Events\CollectingUserData;
use Datalogix\Guardian\Events\ForgettingUserData;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Plugins\RegistersPluginFiles;
use Datalogix\GuardianOAuth\Enums\OAuthAccountEvent;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthIdentities;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class OAuthServiceProvider extends ServiceProvider
{
    use RegistersPluginFiles;

    public function register(): void
    {
        $this->registerPluginFiles('guardian-oauth', dirname(__DIR__));

        $this->app->scoped(OAuthIdentities::class);

        Guardian::registerAccountEvents(OAuthAccountEvent::class);
        Guardian::registerLoginMethod('oauth', fn (array $details): string|array => __('Logged in with :provider', ['provider' => $details['provider'] ?? '']));
        Guardian::registerLoginMethod('oauth_register', fn (array $details): string|array => __('Registered with :provider', ['provider' => $details['provider'] ?? '']));
    }

    public function boot(): void
    {
        Event::listen(CollectingUserData::class, fn (CollectingUserData $event) => $event->addSection(
            'oauth',
            app(OAuthIdentities::class)->linkedTo($event->fortress, $event->user),
        ));

        Event::listen(ForgettingUserData::class, function (ForgettingUserData $event): void {
            if ($event->secretsOnly) {
                app(OAuthIdentities::class)->forgetTokens($event->user);

                return;
            }

            app(OAuthIdentities::class)->forget($event->user);
        });
    }
}
