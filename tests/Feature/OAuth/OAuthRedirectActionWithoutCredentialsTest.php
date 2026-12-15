<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianOAuth\Actions\OAuthRedirect;
use Datalogix\GuardianOAuth\Exceptions\OAuthException;
use Datalogix\GuardianOAuth\OAuthPlugin;

use function Orchestra\Testbench\Pest\defineEnvironment;

pest()->group('socialite');

defineEnvironment(function ($app) {
    // The credentials let the app boot; removing them exercises the runtime check.
    $app['config']->set('services.bitbucket', [
        'client_id' => 'temporary',
        'client_secret' => 'temporary',
    ]);

    $this->withFortresses(fn (): array => [Fortress::make()->basic()->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['bitbucket']))]);
});

it('throws when an enabled provider has no credentials', function () {
    config(['services.bitbucket' => []]);

    expect(fn () => app(OAuthRedirect::class)('bitbucket'))
        ->toThrow(OAuthException::class, OAuthException::providerNotConfigured()->getMessage());
});
