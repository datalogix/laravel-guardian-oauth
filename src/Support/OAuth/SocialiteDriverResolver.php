<?php

namespace Datalogix\GuardianOAuth\Support\OAuth;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;

class SocialiteDriverResolver
{
    public function resolve(string $provider, string $callbackUrl, ?Fortress $fortress = null): Provider
    {
        $plugin = $fortress instanceof Fortress ? OAuthPlugin::for($fortress) : OAuthPlugin::get();
        $options = $plugin->getOAuthProviderOptions($provider);
        $driver = $this->driver($options['driver'], $options['config']);

        // Added to the driver's own scopes, like `scopes()` of Socialite.
        if ($options['scopes'] !== [] && method_exists($driver, 'scopes')) {
            $driver->scopes($options['scopes']);
        }

        if ($options['with'] !== [] && method_exists($driver, 'with')) {
            $driver->with($options['with']);
        }

        if (method_exists($driver, 'redirectUrl')) {
            $driver->redirectUrl($callbackUrl);
        }

        // A code taken on its way back is useless without the verifier kept in the session.
        if (method_exists($driver, 'enablePKCE')) {
            $driver->enablePKCE();
        }

        return $driver;
    }

    /**
     * Socialite's drivers, and those of SocialiteProviders, only read `services.{driver}`: another config is put
     * there while the driver is made, and the driver isn't kept, as Socialite would give it for that name too.
     *
     * @param  string|array<string, mixed>  $config
     */
    protected function driver(string $driver, string|array $config): Provider
    {
        if ($config === "services.{$driver}") {
            return Socialite::driver($driver);
        }

        $manager = Socialite::getFacadeRoot();
        $original = config("services.{$driver}");

        config(["services.{$driver}" => is_string($config) ? config($config) : $config]);

        try {
            return (fn () => $this->createDriver($driver))->call($manager);
        } finally {
            config(["services.{$driver}" => $original]);
        }
    }
}
