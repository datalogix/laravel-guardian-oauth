<?php

namespace Datalogix\GuardianOAuth\Support\OAuth;

use Datalogix\Guardian\AbstractAuthenticationStep;
use Datalogix\Guardian\Support\Flow\LoginAttempt;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Support\Responsable;

class PendingOAuthRegistrationStep extends AbstractAuthenticationStep
{
    /**
     * Started by the social login that found no account, never by logging in.
     */
    public function isRequired(LoginAttempt $login): bool
    {
        return false;
    }

    public function getResponse(): string|Responsable
    {
        return OAuthPlugin::for($this->fortress)->getOAuthCompleteRegistrationFeature()->getResponse();
    }

    public function hasPendingState(): bool
    {
        return OAuthPlugin::for($this->fortress)->hasPendingOAuthRegistration();
    }

    public function resolveUser(): ?Authenticatable
    {
        return null;
    }

    /**
     * There is no user yet: the pending registration is completed by whoever holds the session.
     */
    public function canBeCompletedBy(?Authenticatable $user): bool
    {
        return true;
    }

    public function clear(): void
    {
        OAuthPlugin::for($this->fortress)->clearPendingOAuthRegistration();
    }

    public function authorize(?Authenticatable $user): void
    {
        // The pending session is the authorization: there is no user yet.
    }
}
