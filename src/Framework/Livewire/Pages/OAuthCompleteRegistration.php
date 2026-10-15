<?php

namespace Datalogix\GuardianOAuth\Framework\Livewire\Pages;

use Datalogix\Guardian\Contracts\Identifier;
use Datalogix\Guardian\Framework\Livewire\Pages\Page;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianOAuth\Actions\CompleteOAuthRegistration as CompleteOAuthRegistrationAction;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Illuminate\Support\Arr;
use Livewire\Attributes\Locked;

class OAuthCompleteRegistration extends Page
{
    // The class name would make it o-auth-complete-registration.
    protected string $pageName = 'oauth-complete-registration';

    #[Locked]
    public Identifier $identifierKey;

    public string $login = '';

    public function mount()
    {
        $this->identifierKey = Guardian::getIdentifierKey();
    }

    public function submit()
    {
        $action = app(CompleteOAuthRegistrationAction::class);
        $data = $this->validate($action::rules());

        $result = $action($data);

        return Guardian::respondToAuthenticationFlow($result, OAuthPlugin::get()->getOAuthFeature()->getResponse());
    }

    protected function getViewData(): array
    {
        $pending = OAuthPlugin::get()->getPendingOAuthRegistrationSession();

        return [
            'provider' => Arr::get($pending, 'provider'),
            'email' => Arr::get($pending, 'email'),
        ];
    }
}
