<?php

namespace Datalogix\GuardianOAuth\Http\Responses;

use Datalogix\Guardian\Response\Notifier;
use Datalogix\Guardian\Response\Redirector;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\ProviderName;
use Illuminate\Contracts\Support\Responsable;

class OAuthConnectionsResponse implements Responsable
{
    public function __construct(
        protected string $provider,
        protected bool $linked,
    ) {}

    public function toResponse($request)
    {
        Notifier::notify(
            $this->linked ? 'Your :provider account was linked.' : 'Your :provider account was unlinked.',
            'success',
            ['provider' => ProviderName::of($this->provider)],
        );

        return Redirector::redirect(OAuthPlugin::get()->oauthConnectionsUrl());
    }
}
