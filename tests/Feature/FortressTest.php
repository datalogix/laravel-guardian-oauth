<?php

namespace Datalogix\GuardianOAuth\Tests\Feature;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianOAuth\OAuthPlugin;
use InvalidArgumentException;

test('oauth provider names cannot exceed the column length', function () {
    $provider = str_repeat('a', OAuthPlugin::MAX_PROVIDER_LENGTH + 1);

    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage("OAuth provider [{$provider}] is longer than");

    Fortress::make()->plugin(OAuthPlugin::make(providers: [$provider]));
});

test('oauth provider names up to the column length are accepted', function () {
    $provider = str_repeat('a', OAuthPlugin::MAX_PROVIDER_LENGTH);

    expect(OAuthPlugin::for(Fortress::make()->plugin(OAuthPlugin::make(providers: [$provider])))->getOAuthProviders())->toBe([$provider]);
});
