<?php

namespace Datalogix\GuardianOAuth\Support\OAuth;

use Datalogix\Guardian\Contracts\AuthenticationStep;
use Datalogix\Guardian\Support\SignIn;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Illuminate\Contracts\Auth\Authenticatable;

class PendingOAuthRegistrationStep implements AuthenticationStep
{
    /**
     * Started by the social sign-in that found no account, never by signing in.
     */
    public function isRequired(SignIn $signIn): bool
    {
        return false;
    }

    public function start(SignIn $signIn): void {}

    public function response(): mixed
    {
        return OAuthPlugin::get()->getOAuthCompleteRegistrationFeature()->getResponse();
    }

    public function hasPendingState(): bool
    {
        return OAuthPlugin::get()->hasPendingOAuthRegistration();
    }

    public function resolveUser(): ?Authenticatable
    {
        return null;
    }

    public function isValid(): bool
    {
        return true;
    }

    public function clear(): void
    {
        OAuthPlugin::get()->clearPendingOAuthRegistration();
    }

    public function authorize(?Authenticatable $user): void
    {
        // The pending session is the authorization: there is no user yet.
    }
}
