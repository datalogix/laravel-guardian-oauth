<?php

namespace Datalogix\GuardianOAuth\Http\Middleware;

use Datalogix\GuardianOAuth\Support\OAuth\PendingOAuthRegistrationStep;
use Datalogix\GuardianPluginKit\Http\Middleware\EnsurePendingAuthStepAccess;

class EnsureOAuthCompleteRegistrationAccess extends EnsurePendingAuthStepAccess
{
    public function __construct(PendingOAuthRegistrationStep $step)
    {
        parent::__construct($step);
    }
}
