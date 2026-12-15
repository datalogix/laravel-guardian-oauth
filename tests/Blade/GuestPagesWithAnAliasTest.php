<?php

namespace Datalogix\GuardianOAuth\Tests\Blade;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianOAuth\OAuthPlugin;

use function Orchestra\Testbench\Pest\defineEnvironment;

pest()->group('livewire');

defineEnvironment(function ($app) {
    $app['config']->set('services.github-admin', ['client_id' => 'admin-client-id', 'client_secret' => 'admin-secret']);

    $this->withFortresses(fn (): array => [Fortress::make()->product()->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github-admin' => ['driver' => 'github']]))->default()]);
});

test('the button of a provider of its own name looks like its driver', function () {
    $this->get('/login')->assertOk()
        ->assertSee('GitHub')
        ->assertSee(url('/oauth/github-admin/redirect'), false);
});
