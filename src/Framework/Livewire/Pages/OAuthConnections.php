<?php

namespace Datalogix\GuardianOAuth\Framework\Livewire\Pages;

use Datalogix\Guardian\Exceptions\PasswordConfirmationException;
use Datalogix\Guardian\Framework\Livewire\Pages\Page;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianOAuth\Actions\UnlinkOAuthProvider;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Illuminate\Database\Eloquent\Model;

class OAuthConnections extends Page
{
    // The class name would make it o-auth-connections.
    protected string $pageName = 'oauth-connections';

    /**
     * @return mixed
     */
    public function unlink(string $provider)
    {
        $user = Guardian::user();

        if (! $user instanceof Model) {
            return;
        }

        try {
            $unlinked = app(UnlinkOAuthProvider::class)($user, $provider);
        } catch (PasswordConfirmationException $exception) {
            return Guardian::redirectToPasswordConfirmation($exception, OAuthPlugin::get()->getOAuthConnectionsUrl());
        }

        if ($unlinked) {
            return OAuthPlugin::get()->getOAuthConnectionsFeature()->makeResponse(['provider' => $provider, 'linked' => false]);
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
