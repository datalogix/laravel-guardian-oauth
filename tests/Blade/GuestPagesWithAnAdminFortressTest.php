<?php

namespace Datalogix\GuardianOAuth\Tests\Blade;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianOAuth\OAuthPlugin;

use function Orchestra\Testbench\Pest\defineEnvironment;

pest()->group('livewire');

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [
        Fortress::make()->product()->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github']))->default(),
        Fortress::make()->admin()->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github'])),
    ]);
});

test('the provider buttons lead to the fortress of the page', function () {
    $this->get('/admin/login')->assertOk()->assertSee(url('/admin/oauth/github/redirect'), false);
});
