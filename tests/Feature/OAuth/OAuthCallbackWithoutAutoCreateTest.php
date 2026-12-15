<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianOAuth\Actions\OAuthCallback;
use Datalogix\GuardianOAuth\Exceptions\OAuthException;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Tests\Feature\OAuth\Concerns\MocksSocialite;

use function Orchestra\Testbench\Pest\defineEnvironment;

pest()->group('socialite');

uses(MocksSocialite::class);

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->plugin(OAuthPlugin::make(providers: ['github'], createUserIfMissing: false))]);
});

it('throws no account found instead of creating a user', function () {
    $this->mockSocialiteUser('github', ['id' => 'gh-1', 'email' => 'unknown@example.com']);

    try {
        app(OAuthCallback::class)('github');
        $this->fail('A user was created.');
    } catch (OAuthException $exception) {
        expect($exception->getMessage())->toBe(OAuthException::noAccountFound()->getMessage());
        $this->assertDatabaseMissing('users', ['email' => 'unknown@example.com']);
    }
});
