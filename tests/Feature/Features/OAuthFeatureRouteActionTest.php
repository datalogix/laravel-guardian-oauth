<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\Features;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\FortressRegistry;
use Datalogix\GuardianOAuth\Exceptions\OAuthConfigurationException;
use Datalogix\GuardianOAuth\Http\Controllers\OAuthController;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Tests\Fixtures\CustomOAuthController;
use Datalogix\GuardianOAuth\Tests\TestCase;
use InvalidArgumentException;

class OAuthFeatureRouteActionTest extends TestCase
{
    public function test_register_routes_rejects_a_closure_route_action(): void
    {
        $fortress = Fortress::make()->basic()->plugin(OAuthPlugin::make(providers: ['github'], routeAction: fn () => null));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('cannot handle both the redirect and callback routes');

        OAuthPlugin::for($fortress)->getOAuthFeature()->registerRoutes();
    }

    public function test_register_routes_rejects_an_array_route_action(): void
    {
        $fortress = Fortress::make()->basic()->plugin(OAuthPlugin::make(providers: ['github'], routeAction: [OAuthController::class, 'redirect']));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('must be a single controller class name');

        OAuthPlugin::for($fortress)->getOAuthFeature()->registerRoutes();
    }

    public function test_guardians_controller_and_its_subclasses_handle_signed_in_returns(): void
    {
        $subclass = get_class(new class extends OAuthController {});

        $this->assertTrue(OAuthPlugin::for(Fortress::make()->basic()->plugin(OAuthPlugin::make(providers: ['github'])))->getOAuthFeature()->handlesSignedInReturns());
        $this->assertTrue(OAuthPlugin::for(Fortress::make()->basic()->plugin(OAuthPlugin::make(providers: ['github'], routeAction: $subclass)))->getOAuthFeature()->handlesSignedInReturns());
    }

    public function test_a_controller_of_its_own_offers_no_password_confirmation_with_the_provider(): void
    {
        $fortress = Fortress::make()->basic()->plugin(OAuthPlugin::make(providers: ['github'], routeAction: CustomOAuthController::class));

        $this->assertFalse(OAuthPlugin::for($fortress)->getOAuthFeature()->canConfirmPasswords());
        $this->assertNull(OAuthPlugin::for($fortress)->getOAuthFeature()->getConfirmUrl('github'));
        $this->assertSame([], OAuthPlugin::for($fortress)->getOAuthFeature()->confirmationProvidersFor($this->createUser()));
    }

    public function test_connections_with_a_controller_of_its_own_are_refused(): void
    {
        $registry = new FortressRegistry;
        $registry->register(Fortress::make()->basic()->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github'], routeAction: CustomOAuthController::class, connections: true)));

        $this->expectException(OAuthConfigurationException::class);
        $this->expectExceptionMessage(CustomOAuthController::class);

        $registry->validate();
    }

    public function test_completing_a_registration_is_off_while_oauth_is_off(): void
    {
        $fortress = Fortress::make()->basic()->plugin(OAuthPlugin::make(routeAction: false));

        $this->assertFalse(OAuthPlugin::for($fortress)->getOAuthFeature()->hasFeature());
        $this->assertFalse(OAuthPlugin::for($fortress)->getOAuthCompleteRegistrationFeature()->hasFeature());
    }
}
