<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\Framework\Inertia;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Testing\Fixtures\Enums\CpfIdentifier;
use Datalogix\GuardianOAuth\OAuthPlugin;

use function Orchestra\Testbench\Pest\defineEnvironment;

pest()->group('socialite');

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->inertia()->basic()->identifierType(CpfIdentifier::Cpf)->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github']))]);
});

function startPendingRegistration(bool $asksIdentifier = true): void
{
    OAuthPlugin::get()->startPendingOAuthRegistration(
        provider: 'github',
        providerUserId: 'gh-1',
        email: 'pending@example.com',
        name: 'Pending User',
        avatar: null,
        asksIdentifier: $asksIdentifier,
    );
}

it('renders with a pending registration', function () {
    startPendingRegistration();

    $this->assertInertiaPage($this->inertiaGet('/oauth/complete-registration'), 'Guardian/OAuthCompleteRegistration', [
        'identifierField.key' => 'cpf',
        'provider' => 'GitHub',
        'email' => 'pending@example.com',
        'endpoints.submit' => url('/oauth/complete-registration'),
    ]);
});

it('redirects without a pending registration', function () {
    $this->inertiaGet('/oauth/complete-registration')->assertRedirect();
});

test('submit completes the registration', function () {
    startPendingRegistration();

    $this->inertiaPost('/oauth/complete-registration', ['identifier' => '529.982.247-25'])->assertRedirect();

    $this->assertDatabaseHas('users', ['email' => 'pending@example.com', 'cpf' => '52998224725']);
    $this->assertAuthenticated();
});

test('submit validates the identifier', function () {
    startPendingRegistration();

    $this->inertiaPost('/oauth/complete-registration', ['identifier' => 'not-a-cpf'])->assertSessionHasErrors('identifier');

    $this->assertGuest();
});
