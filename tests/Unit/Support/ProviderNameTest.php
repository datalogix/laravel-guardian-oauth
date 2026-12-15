<?php

namespace Datalogix\GuardianOAuth\Tests\Unit\Support;

use Datalogix\GuardianOAuth\Support\OAuth\ProviderName;

it('names each provider as it writes itself', function (string $provider, string $name) {
    expect(ProviderName::of($provider))->toBe($name);
})->with([
    'github' => ['github', 'GitHub'],
    'gitlab' => ['gitlab', 'GitLab'],
    'linkedin' => ['linkedin-openid', 'LinkedIn'],
    'twitter' => ['twitter', 'X'],
    'google' => ['google', 'Google'],
    'one Guardian does not know' => ['my-provider', 'My Provider'],
]);
