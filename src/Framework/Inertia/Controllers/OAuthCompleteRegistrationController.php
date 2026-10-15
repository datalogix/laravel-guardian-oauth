<?php

namespace Datalogix\GuardianOAuth\Framework\Inertia\Controllers;

use Datalogix\Guardian\Framework\Inertia\Controllers\PageController;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianOAuth\Actions\CompleteOAuthRegistration as CompleteOAuthRegistrationAction;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\ProviderName;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

class OAuthCompleteRegistrationController extends PageController
{
    protected static function page(): string
    {
        return 'oauth-complete-registration';
    }

    protected function props(Request $request): array
    {
        $pending = OAuthPlugin::get()->getPendingOAuthRegistrationSession();

        return [
            'identifier' => $this->identifier(),
            'provider' => filled($provider = Arr::get($pending, 'provider')) ? ProviderName::of($provider) : null,
            'email' => Arr::get($pending, 'email'),
        ];
    }

    public function submit(Request $request)
    {
        $action = app(CompleteOAuthRegistrationAction::class);
        $data = $request->validate($action::rules());

        $result = $action($data);

        return $this->respond(
            Guardian::respondToAuthenticationFlow($result, OAuthPlugin::get()->getOAuthFeature()->getResponse()),
            $request,
        );
    }
}
