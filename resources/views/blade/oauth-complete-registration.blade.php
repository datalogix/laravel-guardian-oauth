<x-guardian::card
    page="oauth-complete-registration"
    :title="__('Complete your registration')"
    :description="__('Logged in with :provider as :email. We just need a bit more information to finish creating your account.', [
        'provider' => filled($provider) ? \Datalogix\GuardianOAuth\OAuthPlugin::get()->getOAuthProviderLabel($provider) : '',
        'email' => $email ?? '',
    ])"
>
    @error('oauth')
        <x-guardian::alert variant="danger">{{ $message }}</x-guardian::alert>
    @enderror

    <x-guardian::form wire:submit="submit">
        @if ($asksIdentifier)
            <x-guardian::identifier :identifier-type="$identifierType" autofocus />
        @endif

        <x-guardian::slot place="register.fields" />

        <x-guardian::button type="submit" full>{{ __('Complete registration') }}</x-guardian::button>
    </x-guardian::form>
</x-guardian::card>
