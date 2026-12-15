<?php

namespace Datalogix\GuardianOAuth\Framework\Inertia\Controllers;

use Datalogix\Guardian\Framework\Inertia\Controllers\PageController;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianOAuth\Actions\CompleteOAuthRegistration as CompleteOAuthRegistrationAction;
use Datalogix\GuardianOAuth\OAuthPlugin;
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
            // The inputs of the fields are those of the registration page, with what they read of its props.
            ...Guardian::getPageProps('register'),
            'identifierField' => $this->identifierField(),
            'provider' => filled($provider = Arr::get($pending, 'provider')) ? OAuthPlugin::get()->getOAuthProviderLabel($provider) : null,
            'email' => Arr::get($pending, 'email'),
            'asksIdentifier' => CompleteOAuthRegistrationAction::asksIdentifierFor($pending),
            'fields' => array_fill_keys(array_keys(Guardian::getRegistrationFields()), null),
            'slots' => [
                ...Guardian::getInertiaSlots(static::page()),
                'register.fields' => Guardian::getInertiaSlots('register')['register.fields'] ?? [],
            ],
        ];
    }

    /**
     * @return mixed
     */
    public function submit(Request $request)
    {
        $action = app(CompleteOAuthRegistrationAction::class);
        $data = $request->validate($action::rules(), [], $action::validationAttributes());

        $result = $action($data);

        return $this->respond(
            $result->toResponse(OAuthPlugin::get()->getOAuthFeature()->getResponse()),
            $request,
        );
    }
}
