<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianOAuth\Actions\OAuthCallback;
use Datalogix\GuardianOAuth\Enums\OAuthEmailCollisionPolicy;
use Datalogix\GuardianOAuth\Exceptions\OAuthException;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Tests\Feature\OAuth\Concerns\MocksSocialite;

use function Orchestra\Testbench\Pest\defineEnvironment;

pest()->group('socialite');

uses(MocksSocialite::class);

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github'], createUserIfMissing: true, emailCollisionPolicy: OAuthEmailCollisionPolicy::LinkExisting))]);
});

it('rejects a user who cannot access the fortress', function () {
    // The account is found and would be linked: only the access of the user stops it.
    $this->createUser(['email' => 'blocked@example.com', 'email_verified_at' => now(), 'can_access' => false]);

    $this->mockSocialiteUser('github', ['id' => 'gh-3', 'email' => 'blocked@example.com', 'email_verified' => true]);

    $this->expectException(OAuthException::class);
    $this->expectExceptionMessage(OAuthException::cannotAccess()->getMessage());

    try {
        app(OAuthCallback::class)('github');
    } finally {
        $this->assertGuest();
        $this->assertDatabaseCount('guardian_oauth_identities', 0);
    }
});
