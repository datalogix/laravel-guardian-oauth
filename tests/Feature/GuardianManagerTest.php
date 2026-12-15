<?php

namespace Datalogix\GuardianOAuth\Tests\Feature;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Http\Responses\LoginResponse;
use Datalogix\Guardian\Support\Flow\PostAuthenticationFlowResult;
use Datalogix\GuardianOAuth\Http\Responses\OAuthCompleteRegistrationResponse;
use Datalogix\GuardianOAuth\OAuthPlugin;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->plugin(OAuthPlugin::make())]);
});

test('the result of the post-authentication flow resolves the right response for each result', function () {
    expect(PostAuthenticationFlowResult::authenticated()->toResponse(LoginResponse::class))->toBeInstanceOf(LoginResponse::class);
    expect(PostAuthenticationFlowResult::pending('oauth-registration')->toResponse(LoginResponse::class))->toBeInstanceOf(OAuthCompleteRegistrationResponse::class);
});
