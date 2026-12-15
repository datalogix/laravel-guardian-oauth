<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Flow\PostAuthenticationFlowResult;
use Datalogix\Guardian\Testing\Fixtures\UserWithoutEmailVerification;
use Datalogix\GuardianOAuth\Actions\OAuthCallback;
use Datalogix\GuardianOAuth\Enums\OAuthEmailCollisionPolicy;
use Datalogix\GuardianOAuth\Exceptions\OAuthException;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Tests\Feature\OAuth\Concerns\MocksSocialite;
use Illuminate\Support\Facades\Hash;

use function Orchestra\Testbench\Pest\defineEnvironment;

// Laravel's default user model keeps `email_verified_at` without implementing `MustVerifyEmail`.

pest()->group('socialite');

uses(MocksSocialite::class);

defineEnvironment(function ($app) {
    $app['config']->set('auth.providers.users.model', UserWithoutEmailVerification::class);

    $this->withFortresses(fn (): array => [Fortress::make()->basic()->plugin(OAuthPlugin::make(providers: ['github'], emailCollisionPolicy: OAuthEmailCollisionPolicy::LinkExisting))]);
});

function createUserWithoutMustVerifyEmail(array $attributes): UserWithoutEmailVerification
{
    return UserWithoutEmailVerification::create(['name' => 'Jane', 'password' => Hash::make('password'), ...$attributes]);
}

test('an account with a verified column is linked', function () {
    $existing = createUserWithoutMustVerifyEmail(['email' => 'jane@example.com', 'email_verified_at' => now()]);
    $this->mockSocialiteUser('github', ['id' => 'gh-1', 'email' => 'jane@example.com', 'email_verified' => true]);

    expect(app(OAuthCallback::class)('github'))->toEqual(PostAuthenticationFlowResult::authenticated());
    expect(Guardian::user()->is($existing))->toBeTrue();
});

test('an account never verified is not', function () {
    createUserWithoutMustVerifyEmail(['email' => 'jane@example.com']);
    $this->mockSocialiteUser('github', ['id' => 'gh-1', 'email' => 'jane@example.com', 'email_verified' => true]);

    expect(fn () => app(OAuthCallback::class)('github'))
        ->toThrow(OAuthException::class, OAuthException::manualLinkRequired()->getMessage());
});
