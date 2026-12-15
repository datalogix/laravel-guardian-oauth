<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\Framework\Livewire;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Framework\Livewire\LivewireAdapter;
use Datalogix\Guardian\Framework\Livewire\Pages\Login;
use Datalogix\GuardianOAuth\Framework\Livewire\Pages\OAuthCompleteRegistration;
use Datalogix\GuardianOAuth\Http\Controllers\OAuthController;
use Datalogix\GuardianOAuth\OAuthPlugin;

pest()->group('livewire');

test('the components are discovered from the enabled features', function () {
    $fortress = Fortress::make()->livewire()->basic('pages')->plugin(OAuthPlugin::make(providers: ['github']));

    $components = (new LivewireAdapter)->components($fortress);

    expect($components)->toContain(Login::class);
    expect($components)->toContain(OAuthCompleteRegistration::class);
});

test('route actions that are not livewire components are ignored', function () {
    $fortress = Fortress::make()->livewire()->id('mixed')
        ->login(routeAction: fn () => 'a closure')
        ->registration(routeAction: OAuthController::class)
        ->passwordReset(
            forgotPasswordRouteAction: [OAuthController::class, 'redirect'],
            resetPasswordRouteAction: false,
        )
        ->logout();

    expect((new LivewireAdapter)->components($fortress))->toBe([]);
});
