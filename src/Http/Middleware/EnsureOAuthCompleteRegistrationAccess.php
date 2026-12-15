<?php

namespace Datalogix\GuardianOAuth\Http\Middleware;

use Datalogix\Guardian\Http\Middleware\EnsurePendingAuthenticationStep;

class EnsureOAuthCompleteRegistrationAccess extends EnsurePendingAuthenticationStep
{
    protected function stepName(): string
    {
        return 'oauth-registration';
    }
}
