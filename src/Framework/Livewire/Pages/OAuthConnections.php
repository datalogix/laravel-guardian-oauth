<?php

namespace Datalogix\GuardianOAuth\Framework\Livewire\Pages;

use Datalogix\Guardian\Exceptions\PasswordConfirmationException;
use Datalogix\Guardian\Framework\Livewire\Pages\Page;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Response\Redirector;
use Datalogix\GuardianOAuth\Actions\UnlinkOAuthProvider;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Session;

class OAuthConnections extends Page
{
    // The class name would make it o-auth-connections.
    protected string $pageName = 'oauth-connections';

    public function unlink(string $provider)
    {
        $user = Guardian::user();

        if (! $user instanceof Model) {
            return;
        }

        try {
            $unlinked = app(UnlinkOAuthProvider::class)($user, $provider);
        } catch (PasswordConfirmationException $exception) {
            $url = Guardian::passwordConfirmationUrl() ?? throw $exception;

            Session::put('url.intended', OAuthPlugin::get()->oauthConnectionsUrl());

            return Redirector::redirect($url);
        }

        if ($unlinked) {
            return app(OAuthPlugin::get()->getOAuthConnectionsFeature()->getResponse(), ['provider' => $provider, 'linked' => false]);
        }
    }

    protected function getViewData(): array
    {
        $user = Guardian::user();

        return [
            'connections' => $user instanceof Model ? OAuthPlugin::get()->getOAuthConnectionsFeature()->connectionsFor($user) : [],
        ];
    }
}
