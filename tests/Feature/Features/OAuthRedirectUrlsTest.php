<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\Features;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianOAuth\Enums\OAuthEmailCollisionPolicy;
use Datalogix\GuardianOAuth\Exceptions\OAuthConfigurationException;
use Datalogix\GuardianOAuth\OAuthPlugin;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [
        Fortress::make()->basic()->emailVerification()->plugin(OAuthPlugin::make(providers: ['github'])),
        Fortress::make()->admin()->emailVerification()->plugin(OAuthPlugin::make(providers: ['github'])),
    ]);
});

test('the buttons of a fortress link to its own routes', function () {
    expect(OAuthPlugin::for(Guardian::getFortress('admin'))->getOAuthFeature()->getRedirectUrls())
        ->toBe(['github' => url('/admin/oauth/github/redirect')]);
});

test('no button leads anywhere without the routes', function () {
    expect(OAuthPlugin::for(Fortress::make()->basic()->plugin(OAuthPlugin::make(oauthRouteAction: false, providers: ['github'])))->getOAuthFeature()->getRedirectUrls())->toBe([]);
});

test('the collision policy can be given by its name', function () {
    expect(OAuthPlugin::for(Fortress::make()->basic()->plugin(OAuthPlugin::make(emailCollisionPolicy: 'link_existing')))->getOAuthEmailCollisionPolicy())->toBe(OAuthEmailCollisionPolicy::LinkExisting);

    $this->expectException(OAuthConfigurationException::class);

    Fortress::make()->basic()->plugin(OAuthPlugin::make(emailCollisionPolicy: 'merge'));
});
