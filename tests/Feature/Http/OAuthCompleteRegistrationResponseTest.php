<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\Http;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianOAuth\Http\Responses\OAuthCompleteRegistrationResponse;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Tests\TestCase;
use Illuminate\Http\Request;

class OAuthCompleteRegistrationResponseTest extends TestCase
{
    protected function fortresses(): array
    {
        return [Fortress::make()->basic()->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github']))];
    }

    public function test_oauth_complete_registration_response_redirects_to_the_registration_page(): void
    {
        $response = (new OAuthCompleteRegistrationResponse)->toResponse(Request::create('/'));

        $this->assertSame(OAuthPlugin::get()->getOAuthCompleteRegistrationFeature()->getUrl(), $response->getTargetUrl());
    }
}
