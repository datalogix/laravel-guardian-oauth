<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Testing\Fixtures\User;
use Datalogix\GuardianOAuth\Actions\OAuthCallback;
use Datalogix\GuardianOAuth\Enums\OAuthEmailCollisionPolicy;
use Datalogix\GuardianOAuth\Exceptions\OAuthException;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Tests\Feature\OAuth\Concerns\MocksSocialite;
use Illuminate\Support\Facades\Log;

use function Orchestra\Testbench\Pest\defineEnvironment;

pest()->group('socialite');

uses(MocksSocialite::class);

defineEnvironment(function ($app) {
    $app['config']->set('services.discord', [
        'client_id' => 'test-discord-client-id',
        'client_secret' => 'test-discord-client-secret',
        'redirect' => 'http://localhost/oauth/discord/callback',
    ]);

    $this->withFortresses(fn (): array => [
        Fortress::make()->basic()->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(
            providers: ['github', 'discord'],
            emailCollisionPolicy: OAuthEmailCollisionPolicy::LinkExisting,
            createUserIfMissing: true,
            // "verified" means the e-mail for Discord; everywhere else the standard claim tells.
            emailVerifiedUsing: fn ($user, array $raw, string $provider) => match ($provider) {
                'discord' => (bool) ($raw['verified'] ?? false),
                default => (bool) ($raw['email_verified'] ?? false),
            },
        )),
    ]);
});

test('the closure can trust a claim for one provider only', function () {
    $existing = $this->createUser(['email' => 'discord@example.com', 'email_verified_at' => now()]);

    $this->mockSocialiteUser('discord', ['id' => 'dc-1', 'email' => 'discord@example.com', 'verified' => true]);

    app(OAuthCallback::class)('discord');

    expect(Guardian::user()->is($existing))->toBeTrue();
});

test('the same claim is not trusted for another provider', function () {
    $this->createUser(['email' => 'github@example.com', 'email_verified_at' => now()]);

    $this->mockSocialiteUser('github', ['id' => 'gh-1', 'email' => 'github@example.com', 'verified' => true]);

    expect(fn () => app(OAuthCallback::class)('github'))
        ->toThrow(OAuthException::class, OAuthException::emailAlreadyExists()->getMessage());
});

test('the standard claim still works for the others', function () {
    $existing = $this->createUser(['email' => 'standard@example.com', 'email_verified_at' => now()]);

    $this->mockSocialiteUser('github', ['id' => 'gh-2', 'email' => 'standard@example.com', 'email_verified' => true]);

    app(OAuthCallback::class)('github');

    expect(Guardian::user()->is($existing))->toBeTrue();
});

test('a new user is created only when its own provider verified the e-mail', function () {
    $this->mockSocialiteUser('discord', ['id' => 'dc-2', 'email' => 'new-discord@example.com', 'verified' => true]);
    app(OAuthCallback::class)('discord');
    $this->app['auth']->guard()->logout();

    expect(User::whereEmail('new-discord@example.com')->firstOrFail()->email_verified_at)->not->toBeNull();

    // The same claim means nothing for GitHub, so its e-mail is not taken as verified.
    $this->mockSocialiteUser('github', ['id' => 'gh-3', 'email' => 'new-github@example.com', 'verified' => true]);

    try {
        app(OAuthCallback::class)('github');
        $this->fail('An account was created for an e-mail the provider did not verify.');
    } catch (OAuthException) {
        $this->assertDatabaseMissing('users', ['email' => 'new-github@example.com']);
    }
});

test('a closure that decided leaves nothing to warn about', function () {
    Log::spy();
    $this->createUser(['email' => 'quiet@example.com', 'email_verified_at' => now()]);

    $this->mockSocialiteUser('github', ['id' => 'gh-4', 'email' => 'quiet@example.com', 'verified' => true]);

    try {
        app(OAuthCallback::class)('github');
        $this->fail('The account was linked.');
    } catch (OAuthException) {
        Log::shouldNotHaveReceived('warning');
    }
});
