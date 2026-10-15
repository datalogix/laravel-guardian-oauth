<?php

namespace Datalogix\GuardianOAuth\Http\Responses;

use Datalogix\Guardian\Response\Redirector;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Illuminate\Contracts\Support\Responsable;

class OAuthCompleteRegistrationResponse implements Responsable
{
    public function toResponse($request)
    {
        return Redirector::redirect(OAuthPlugin::get()->getOAuthCompleteRegistrationFeature()->getUrl(), false);
    }
}
