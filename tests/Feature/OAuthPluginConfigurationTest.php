<?php

namespace Datalogix\GuardianOAuth\Tests\Feature;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianOAuth\OAuthPlugin;
use InvalidArgumentException;

it('rejects a blank provider value', function () {
    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage('index [1]');

    Fortress::make()->plugin(OAuthPlugin::make(providers: ['github', '']));
});

it('rejects a non-string provider value', function () {
    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage('Invalid value at index [0]');

    Fortress::make()->plugin(OAuthPlugin::make(providers: [123]));
});

test('enabled for tells whether a fortress logs in with a provider', function () {
    expect(OAuthPlugin::enabledFor(Fortress::make()->plugin(OAuthPlugin::make(providers: ['github']))))->toBeTrue();
    expect(OAuthPlugin::enabledFor(Fortress::make()->plugin(OAuthPlugin::make(providers: ['github'], oauth: false))))->toBeFalse();
    expect(OAuthPlugin::enabledFor(Fortress::make()->plugin(OAuthPlugin::make(providers: ['github'], oauthRouteAction: false))))->toBeFalse();
    expect(OAuthPlugin::enabledFor(Fortress::make()))->toBeFalse();
});

test('connections can be turned off again', function () {
    $plugin = OAuthPlugin::make(providers: ['github'], oauthConnections: true);
    Fortress::make()->basic()->plugin($plugin);

    expect($plugin->getOAuthConnectionsFeature()->isEnabled())->toBeTrue();

    $plugin->configure(oauthConnections: false);

    expect($plugin->getOAuthConnectionsFeature()->isEnabled())->toBeFalse();
});
