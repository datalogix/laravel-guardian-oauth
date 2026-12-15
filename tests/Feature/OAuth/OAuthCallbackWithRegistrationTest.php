<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianOAuth\Actions\OAuthCallback;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Tests\Feature\OAuth\Concerns\MocksSocialite;

use function Orchestra\Testbench\Pest\defineEnvironment;

pest()->group('socialite');

uses(MocksSocialite::class);

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->product()->default()->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github']))]);
});

test('a fortress with registration creates users by default', function () {
    $this->mockSocialiteUser('github', ['id' => 'gh-1', 'email' => 'newcomer@example.com', 'name' => 'Newcomer', 'email_verified' => true]);

    app(OAuthCallback::class)('github');

    $this->assertDatabaseHas('users', ['email' => 'newcomer@example.com']);
});
