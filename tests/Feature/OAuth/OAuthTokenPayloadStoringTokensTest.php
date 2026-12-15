<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthTokenPayload;
use Datalogix\GuardianOAuth\Tests\Feature\OAuth\Concerns\MocksSocialite;

use function Orchestra\Testbench\Pest\defineEnvironment;

uses(MocksSocialite::class);

pest()->group('socialite');

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->plugin(OAuthPlugin::make(providers: ['github'], storeTokens: true))]);
});

test('the tokens are kept when the fortress stores them', function () {
    $payload = (new OAuthTokenPayload)->toStore(Guardian::getDefaultFortress(), $this->fakeSocialiteUser(['token' => 'access-token']));

    expect($payload['access_token'])->toBe('access-token');
});
