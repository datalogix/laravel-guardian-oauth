<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\Features;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\FortressRegistry;
use Datalogix\GuardianOAuth\Exceptions\OAuthConfigurationException;
use Datalogix\GuardianOAuth\Http\Controllers\OAuthController;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Tests\Fixtures\CustomOAuthController;
use InvalidArgumentException;

test('registering the routes rejects a closure route action', function () {
    $fortress = Fortress::make()->basic()->plugin(OAuthPlugin::make(providers: ['github'], oauthRouteAction: fn () => null));

    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage('cannot handle both the redirect and callback routes');

    OAuthPlugin::for($fortress)->getOAuthFeature()->registerRoutes();
});

test('registering the routes rejects an array route action', function () {
    $fortress = Fortress::make()->basic()->plugin(OAuthPlugin::make(providers: ['github'], oauthRouteAction: [OAuthController::class, 'redirect']));

    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage('must be a single controller class name');

    OAuthPlugin::for($fortress)->getOAuthFeature()->registerRoutes();
});

test("guardian's controller and its subclasses handle authenticated returns", function () {
    $subclass = (new class extends OAuthController {})::class;

    expect(OAuthPlugin::for(Fortress::make()->basic()->plugin(OAuthPlugin::make(providers: ['github'])))->getOAuthFeature()->handlesAuthenticatedReturns())->toBeTrue();
    expect(OAuthPlugin::for(Fortress::make()->basic()->plugin(OAuthPlugin::make(providers: ['github'], oauthRouteAction: $subclass)))->getOAuthFeature()->handlesAuthenticatedReturns())->toBeTrue();
});

test('a controller of its own offers no password confirmation with the provider', function () {
    $fortress = Fortress::make()->basic()->plugin(OAuthPlugin::make(providers: ['github'], oauthRouteAction: CustomOAuthController::class));

    expect(OAuthPlugin::for($fortress)->getOAuthFeature()->canConfirmPasswords())->toBeFalse();
    expect(OAuthPlugin::for($fortress)->getOAuthFeature()->getConfirmUrl('github'))->toBeNull();
    expect(OAuthPlugin::for($fortress)->getOAuthFeature()->confirmationProvidersFor($this->createUser()))->toBe([]);
});

test('connections with a controller of its own are refused', function () {
    $registry = new FortressRegistry;
    $registry->register(Fortress::make()->basic()->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github'], oauthRouteAction: CustomOAuthController::class, oauthConnections: true)));

    $this->expectException(OAuthConfigurationException::class);
    $this->expectExceptionMessage(OAuthConfigurationException::connectionsNeedGuardianController('default', CustomOAuthController::class)->getMessage());

    $registry->validate();
});

test('asking for a manual link without the connections page is refused', function () {
    $registry = new FortressRegistry;
    $registry->register(Fortress::make()->basic()->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github'], emailCollisionPolicy: 'require_manual_link')));

    $this->expectException(OAuthConfigurationException::class);
    $this->expectExceptionMessage(OAuthConfigurationException::manualLinkNeedsConnections('default')->getMessage());

    $registry->validate();
});

test('completing a registration is off while oauth is off', function () {
    $fortress = Fortress::make()->basic()->plugin(OAuthPlugin::make(oauthRouteAction: false));

    expect(OAuthPlugin::for($fortress)->getOAuthFeature()->isEnabled())->toBeFalse();
    expect(OAuthPlugin::for($fortress)->getOAuthCompleteRegistrationFeature()->isEnabled())->toBeFalse();
});
