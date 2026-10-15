<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\Framework\Inertia;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianPluginKit\Testing\Attributes\WithFortresses;
use PHPUnit\Framework\Attributes\Group;

#[Group('inertia')]
class LoginControllerTest extends InertiaTestCase
{
    protected function withOAuthProviders(): array
    {
        return [Fortress::make()->inertia()->product()->default()->plugin(OAuthPlugin::make(providers: ['github']))];
    }

    #[WithFortresses('withOAuthProviders')]
    public function test_the_login_and_sign_up_pages_list_the_oauth_providers(): void
    {
        $providers = [['name' => 'github', 'label' => 'GitHub', 'url' => url('/oauth/github/redirect')]];

        $this->assertPage($this->inertiaGet('/login'), 'Guardian/Login', ['oauthProviders' => $providers]);
        $this->assertPage($this->inertiaGet('/sign-up'), 'Guardian/SignUp', ['oauthProviders' => $providers]);
    }
}
