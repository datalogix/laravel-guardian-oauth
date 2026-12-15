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
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github'], emailCollisionPolicy: OAuthEmailCollisionPolicy::RequireManualLink, oauthConnections: true))]);
});

it('asks for a manual link even when the e-mail is verified', function () {
    $this->createUser(['email' => 'existing@example.com', 'email_verified_at' => now()]);

    $this->mockSocialiteUser('github', ['id' => 'gh-8', 'email' => 'existing@example.com', 'email_verified' => true]);

    try {
        app(OAuthCallback::class)('github');
        $this->fail('The account was linked.');
    } catch (OAuthException $exception) {
        expect($exception->getMessage())->toBe(OAuthException::manualLinkRequired()->getMessage());
        $this->assertGuest();
    }
});
