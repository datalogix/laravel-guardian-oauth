<?php

namespace Datalogix\GuardianOAuth\Tests\Unit\Support;

use Datalogix\GuardianOAuth\Support\OAuth\ProviderIcon;

it('gives each provider its icon', function (string $provider, string $icon) {
    expect(ProviderIcon::of($provider))->toBe($icon);
})->with([
    'github' => ['github', 'logos:github-icon'],
    'apple' => ['apple', 'simple-icons:apple'],
    'linkedin' => ['linkedin-openid', 'logos:linkedin-icon'],
    'twitter' => ['twitter', 'simple-icons:x'],
    'one Guardian does not know' => ['keycloak', 'ph:key'],
]);
