<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\PendingOAuthRegistrationStep;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->plugin(OAuthPlugin::make(providers: ['github']))]);
});

test('the pending state reflects a pending oauth registration', function () {
    $step = new PendingOAuthRegistrationStep(OAuthPlugin::get()->getFortress());

    expect($step->hasPendingState())->toBeFalse();

    OAuthPlugin::get()->startPendingOAuthRegistration(
        provider: 'github',
        providerUserId: 'gh-1',
        email: 'pending@example.com',
        name: 'Pending User',
        avatar: null,
    );

    expect($step->hasPendingState())->toBeTrue();
});

test('clear removes the pending registration session', function () {
    OAuthPlugin::get()->startPendingOAuthRegistration(
        provider: 'github',
        providerUserId: 'gh-2',
        email: 'pending2@example.com',
        name: 'Pending User Two',
        avatar: null,
    );

    $step = new PendingOAuthRegistrationStep(OAuthPlugin::get()->getFortress());
    expect($step->hasPendingState())->toBeTrue();

    $step->clear();

    expect($step->hasPendingState())->toBeFalse()
        ->and(OAuthPlugin::get()->hasPendingOAuthRegistration())->toBeFalse();
});
