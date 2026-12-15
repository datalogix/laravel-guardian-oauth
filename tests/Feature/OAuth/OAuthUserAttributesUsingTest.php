<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Testing\Fixtures\User;
use Datalogix\GuardianOAuth\Actions\OAuthCallback;
use Datalogix\GuardianOAuth\Tests\Concerns\MakesOAuthPluginWithUserAttributes;
use Datalogix\GuardianOAuth\Tests\Feature\OAuth\Concerns\MocksSocialite;

use function Orchestra\Testbench\Pest\defineEnvironment;

uses(MocksSocialite::class, MakesOAuthPluginWithUserAttributes::class);

pest()->group('socialite');

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->emailVerification(isRequired: false)->plugin($this->pluginWithUserAttributes())]);
});

test('the attributes are kept with the user made by the provider', function () {
    $this->mockSocialiteUser('github', ['id' => 'gh-1', 'email' => 'ana@example.com', 'email_verified' => true, 'nickname' => 'ana', 'given_name' => 'Ana', 'family_name' => 'Lima']);

    app(OAuthCallback::class)('github');

    $user = User::whereEmail('ana@example.com')->firstOrFail();
    expect($user->name)->toBe('Ana Lima')
        ->and($user->username)->toBe('github-ana');
});

test('they do not change what logging in relies on', function () {
    $this->mockSocialiteUser('github', ['id' => 'gh-1', 'email' => 'ana@example.com', 'email_verified' => true, 'given_name' => 'Ana', 'family_name' => 'Lima']);

    app(OAuthCallback::class)('github');

    $user = User::whereEmail('ana@example.com')->firstOrFail();
    expect($user->password)->not->toBe('known')
        ->and($user->email_verified_at)->not->toBeNull();
    $this->assertDatabaseMissing('users', ['email' => 'someone-else@example.com']);
});
