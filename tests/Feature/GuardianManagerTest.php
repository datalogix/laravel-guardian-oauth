<?php

namespace Datalogix\GuardianOAuth\Tests\Feature;

use Datalogix\Guardian\Http\Responses\LoginResponse;
use Datalogix\Guardian\Support\AuthenticationFlowResult;
use Datalogix\GuardianOAuth\Http\Responses\OAuthCompleteRegistrationResponse;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Tests\TestCase;

class GuardianManagerTest extends TestCase
{
    public function test_respond_to_auth_flow_resolves_the_correct_response_for_each_result(): void
    {
        $manager = app('guardian');

        // basic() alone does not configure OAuth.
        $manager->plugin(OAuthPlugin::make());

        $this->assertInstanceOf(LoginResponse::class, $manager->respondToAuthenticationFlow(AuthenticationFlowResult::authenticated(), LoginResponse::class));
        $this->assertInstanceOf(OAuthCompleteRegistrationResponse::class, $manager->respondToAuthenticationFlow(AuthenticationFlowResult::pending('oauth-registration'), LoginResponse::class));
    }
}
