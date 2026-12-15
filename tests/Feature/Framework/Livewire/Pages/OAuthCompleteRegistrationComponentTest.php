<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\Framework\Livewire\Pages;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Testing\Fixtures\Enums\CpfIdentifier;
use Datalogix\GuardianOAuth\Framework\Livewire\Pages\OAuthCompleteRegistration;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Livewire\Livewire;

use function Orchestra\Testbench\Pest\defineEnvironment;

pest()->group('livewire', 'socialite');

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->identifierType(CpfIdentifier::Cpf)->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github']))]);
});

function startPendingRegistration(): void
{
    OAuthPlugin::get()->startPendingOAuthRegistration(
        provider: 'github',
        providerUserId: 'gh-1',
        email: 'pending@example.com',
        name: 'Pending User',
        avatar: null,
    );
}

it('renders with a pending registration', function () {
    startPendingRegistration();

    Livewire::test(OAuthCompleteRegistration::class)->assertOk();
});

test('submit completes the registration', function () {
    startPendingRegistration();

    Livewire::test(OAuthCompleteRegistration::class)
        ->set('identifier', '529.982.247-25')
        ->call('submit');

    $this->assertDatabaseHas('users', ['email' => 'pending@example.com', 'cpf' => '52998224725']);
    expect(Guardian::isAuthenticated())->toBeTrue();
});

test('submit validates the identifier', function () {
    startPendingRegistration();

    Livewire::test(OAuthCompleteRegistration::class)
        ->set('identifier', 'not-a-cpf')
        ->call('submit')
        ->assertHasErrors('identifier');
});
