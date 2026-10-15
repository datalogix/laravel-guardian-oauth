<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\Features;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianOAuth\Enums\OAuthEmailCollisionPolicy;
use Datalogix\GuardianOAuth\Exceptions\OAuthConfigurationException;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Tests\TestCase;

class OAuthRedirectUrlsTest extends TestCase
{
    protected function fortresses(): array
    {
        return [
            Fortress::make()->basic()->emailVerification()->plugin(OAuthPlugin::make(providers: ['github'])),
            Fortress::make()->admin()->emailVerification()->plugin(OAuthPlugin::make(providers: ['github'])),
        ];
    }

    public function test_the_buttons_of_a_fortress_link_to_its_own_routes(): void
    {
        $this->assertSame(
            ['github' => url('/admin/oauth/github/redirect')],
            OAuthPlugin::for(Guardian::getFortress('admin'))->getOAuthFeature()->getRedirectUrls(),
        );
    }

    public function test_no_button_leads_anywhere_without_the_routes(): void
    {
        $this->assertSame([], OAuthPlugin::for(Fortress::make()->basic()->plugin(OAuthPlugin::make(routeAction: false, providers: ['github'])))->getOAuthFeature()->getRedirectUrls());
    }

    public function test_the_collision_policy_can_be_given_by_its_name(): void
    {
        $this->assertSame(OAuthEmailCollisionPolicy::LinkExisting, OAuthPlugin::for(Fortress::make()->basic()->plugin(OAuthPlugin::make(emailCollisionPolicy: 'link_existing')))->getOAuthEmailCollisionPolicy());

        $this->expectException(OAuthConfigurationException::class);

        Fortress::make()->basic()->plugin(OAuthPlugin::make(emailCollisionPolicy: 'merge'));
    }
}
