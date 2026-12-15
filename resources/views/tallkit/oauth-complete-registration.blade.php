<div class="space-y-6">
    <x-guardian::slot place="oauth-complete-registration.top" />

    <tk:form.section
        title:level="1"
        :toast="false"
        :title="__('Complete your registration')"
        :subtitle="__('Logged in with :provider as :email. We just need a bit more information to finish creating your account.', [
            'provider' => filled($provider) ? \Datalogix\GuardianOAuth\OAuthPlugin::get()->getOAuthProviderLabel($provider) : '',
            'email' => $email ?? '',
        ])"
    >
        <x-guardian::slot place="oauth-complete-registration.before" />

        @error('oauth')
            <tk:alert type="danger" :$message />
        @enderror

        @if ($asksIdentifier)
            <x-guardian::identifier :identifier-type="$identifierType" autofocus />
        @endif

        <x-guardian::slot place="register.fields" />

        <tk:submit :label="__('Complete registration')" class="w-full" variant="accent" />
    </tk:form.section>

    <x-guardian::slot place="oauth-complete-registration.after" />
</div>
