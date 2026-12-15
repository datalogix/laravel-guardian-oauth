<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\Auth;

use Datalogix\Guardian\Events\CollectingUserData;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthIdentities;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->plugin(OAuthPlugin::make(providers: ['github']))->emailVerification(isRequired: false)]);
});

it('gives what guardian keeps and no secret', function () {
    $user = $this->createUser();
    app(OAuthIdentities::class)->link(Guardian::getCurrentOrDefaultFortress(), $user, 'github', 'gh-1', 'jane@github.test', accessToken: 'secret-token');

    event($collecting = new CollectingUserData(Guardian::getCurrentOrDefaultFortress(), $user));
    $data = $collecting->sections();

    expect($data['oauth']['github']['email'])->toBe('jane@github.test');
    expect(json_encode($data))->not->toContain('secret-token');
});
