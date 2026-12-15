<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\Http;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianOAuth\Http\Responses\OAuthCompleteRegistrationResponse;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Illuminate\Http\Request;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github']))]);
});

it('redirects to the page completing the registration', function () {
    $response = (new OAuthCompleteRegistrationResponse)->toResponse(Request::create('/'));

    expect($response->getTargetUrl())->toBe(OAuthPlugin::get()->getOAuthCompleteRegistrationFeature()->getUrl());
});
