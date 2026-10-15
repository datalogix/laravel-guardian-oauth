<?php

namespace Datalogix\GuardianOAuth\Support\OAuth;

use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;

class SocialiteDriverResolver
{
    public function resolve(string $provider, string $callbackUrl): Provider
    {
        $driver = Socialite::driver($provider);

        if (method_exists($driver, 'redirectUrl')) {
            $driver->redirectUrl($callbackUrl);
        }

        // A code taken on its way back is useless without the verifier kept in the session.
        if (method_exists($driver, 'enablePKCE')) {
            $driver->enablePKCE();
        }

        return $driver;
    }
}
