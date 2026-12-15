<?php

namespace Datalogix\GuardianOAuth\Http\Responses;

use Datalogix\Guardian\Support\Routing\Redirector;
use Datalogix\Guardian\Support\Status;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Illuminate\Contracts\Support\Responsable;

class OAuthConnectionsResponse implements Responsable
{
    public function __construct(
        protected string $provider,
        protected bool $linked,
    ) {}

    public function toResponse($request)
    {
        Status::flash(
            $this->linked ? 'Your :provider account was linked.' : 'Your :provider account was unlinked.',
            'success',
            ['provider' => OAuthPlugin::get()->getOAuthProviderLabel($this->provider)],
        );

        return Redirector::redirect(OAuthPlugin::get()->getOAuthConnectionsUrl());
    }
}
