<?php

namespace Datalogix\GuardianOAuth\Tests\Feature;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianOAuth\OAuthPlugin;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function ($app) {
    $app['config']->set('guardian.migrations', false);

    $this->withFortresses(fn (): array => [Fortress::make()->basic()->emailVerification()->plugin(OAuthPlugin::make(providers: ['github']))]);
});

test('the migrations are not loaded when disabled', function () {
    $paths = implode('|', $this->loadedMigrations());

    expect($paths)->not->toContain('create_oauth_identities_table');
});
