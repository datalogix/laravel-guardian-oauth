<?php

namespace Datalogix\GuardianOAuth\Framework\Livewire\Pages;

use Datalogix\Guardian\Contracts\IdentifierType;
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
    public IdentifierType $identifierType;

    public string $identifier = '';

    /**
     * Those of `registrationField()`, by name, with their inputs in the `register.fields` slot.
     *
     * @var array<string, mixed>
     */
    public array $fields = [];

    /**
     * @return void
     */
    public function mount()
    {
        $this->identifierType = Guardian::getIdentifierType();
        $this->fields = array_fill_keys(array_keys(Guardian::getRegistrationFields()), null);
    }

    /**
     * @return mixed
     */
    public function submit()
    {
        $action = app(CompleteOAuthRegistrationAction::class);
        $data = $this->validate($action::rules(), [], $action::validationAttributes());

        $result = $action($data);

        return $result->toResponse(OAuthPlugin::get()->getOAuthFeature()->getResponse());
    }

    protected function getViewData(): array
    {
        $pending = OAuthPlugin::get()->getPendingOAuthRegistrationSession();

        return [
            'provider' => Arr::get($pending, 'provider'),
            'email' => Arr::get($pending, 'email'),
            'asksIdentifier' => CompleteOAuthRegistrationAction::asksIdentifierFor($pending),
        ];
    }
}
