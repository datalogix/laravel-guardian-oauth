<?php

namespace Datalogix\GuardianOAuth\Framework\Inertia\Controllers;

use Datalogix\Guardian\Exceptions\PasswordConfirmationException;
use Datalogix\Guardian\Framework\Inertia\Controllers\PageController;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Response\Redirector;
use Datalogix\GuardianOAuth\Actions\UnlinkOAuthProvider;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Session;

class OAuthConnectionsController extends PageController
{
    protected static function page(): string
    {
        return 'oauth-connections';
    }

    public static function endpoints(): array
    {
        return [
            'unlink' => ['delete', '/{provider}', 'unlink', ['provider' => '[A-Za-z0-9_-]+']],
        ];
    }

    protected function props(Request $request): array
    {
        $user = Guardian::user();
        $feature = OAuthPlugin::get()->getOAuthConnectionsFeature();

        return [
            'connections' => array_map(fn (array $connection) => [
                ...$connection,
                'unlinkUrl' => $feature->getEndpointUrl('unlink', ['provider' => $connection['provider']]),
            ], $user instanceof Model ? $feature->connectionsFor($user) : []),
        ];
    }

    public function unlink(Request $request, string $provider)
    {
        $user = Guardian::user();

        if (! $user instanceof Model) {
            return back();
        }

        try {
            $unlinked = app(UnlinkOAuthProvider::class)($user, $provider);
        } catch (PasswordConfirmationException $exception) {
            $url = Guardian::passwordConfirmationUrl() ?? throw $exception;

            Session::put('url.intended', OAuthPlugin::get()->oauthConnectionsUrl());

            return Redirector::redirect($url);
        }

        if (! $unlinked) {
            return back();
        }

        return $this->respond(
            app(OAuthPlugin::get()->getOAuthConnectionsFeature()->getResponse(), ['provider' => $provider, 'linked' => false]),
            $request,
        );
    }
}
