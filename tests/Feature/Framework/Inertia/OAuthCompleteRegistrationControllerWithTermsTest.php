<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\Framework\Inertia;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianOAuth\OAuthPlugin;

use function Orchestra\Testbench\Pest\defineEnvironment;

pest()->group('socialite');

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->inertia()->basic()->emailVerification(isRequired: false)
        ->registrationField('terms', ['accepted'], save: fn () => null)
        ->slot('register.fields', 'terms', inertia: 'TermsAcceptance')
        ->pageProps('register', 'terms', fn () => ['termsDocuments' => ['terms']])
        ->plugin(OAuthPlugin::make(providers: ['github']))]);
});

function startPendingRegistrationWithoutIdentifier(): void
{
    OAuthPlugin::get()->startPendingOAuthRegistration(
        provider: 'github',
        providerUserId: 'gh-1',
        email: 'pending@example.com',
        name: 'Pending User',
        avatar: null,
        asksIdentifier: false,
    );
}

it('shows the fields of the registration without the identifier', function () {
    startPendingRegistrationWithoutIdentifier();

    $this->assertInertiaPage($this->inertiaGet('/oauth/complete-registration'), 'Guardian/OAuthCompleteRegistration', [
        'asksIdentifier' => false,
        'fields' => ['terms' => null],
        // The inputs of the registration page, with the props they read.
        'slots' => ['register.fields' => ['TermsAcceptance']],
        'termsDocuments' => ['terms'],
    ]);
});

test('submit validates the fields of the registration', function () {
    startPendingRegistrationWithoutIdentifier();

    $this->inertiaPost('/oauth/complete-registration', [])->assertSessionHasErrors('fields.terms');
    $this->assertGuest();

    $this->inertiaPost('/oauth/complete-registration', ['fields' => ['terms' => true]])->assertRedirect();
    $this->assertDatabaseHas('users', ['email' => 'pending@example.com']);
    $this->assertAuthenticated();
});
