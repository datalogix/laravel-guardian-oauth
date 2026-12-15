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
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github'], emailCollisionPolicy: OAuthEmailCollisionPolicy::DenyWithError))]);
});

it('denies when the e-mail already belongs to another account', function () {
    $this->createUser(['email' => 'existing@example.com', 'email_verified_at' => now()]);

    $this->mockSocialiteUser('github', ['id' => 'gh-5', 'email' => 'existing@example.com']);

    expect(fn () => app(OAuthCallback::class)('github'))
        ->toThrow(OAuthException::class, OAuthException::emailAlreadyExists()->getMessage());
});
