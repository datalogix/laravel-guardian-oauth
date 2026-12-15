<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Flow\PostAuthenticationFlowResult;
use Datalogix\GuardianOAuth\Actions\OAuthCallback;
use Datalogix\GuardianOAuth\Enums\OAuthEmailCollisionPolicy;
use Datalogix\GuardianOAuth\Exceptions\OAuthException;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Tests\Feature\OAuth\Concerns\MocksSocialite;

use function Orchestra\Testbench\Pest\defineEnvironment;

pest()->group('socialite');

uses(MocksSocialite::class);

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [
        Fortress::make()->basic()->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(
            providers: ['github'],
            emailCollisionPolicy: OAuthEmailCollisionPolicy::LinkExisting,
            createUserIfMissing: true,
            emailVerifiedUsing: fn ($oauthUser, $raw) => $oauthUser->getNickname() === 'trusted',
        )),
    ]);
});

test('the custom closure is used to determine the e-mail verification', function () {
    $existing = $this->createUser(['email' => 'closure@example.com', 'email_verified_at' => now()]);

    // No verified claim: the closure decides.
    $this->mockSocialiteUser('github', ['id' => 'gh-1', 'email' => 'closure@example.com', 'nickname' => 'trusted']);

    $result = app(OAuthCallback::class)('github');

    expect($result)->toEqual(PostAuthenticationFlowResult::authenticated());
    expect(Guardian::user()->is($existing))->toBeTrue();
});

test('the closure returning false still denies the link', function () {
    $this->createUser(['email' => 'closure2@example.com', 'email_verified_at' => now()]);

    $this->mockSocialiteUser('github', ['id' => 'gh-2', 'email' => 'closure2@example.com', 'nickname' => 'untrusted']);

    expect(fn () => app(OAuthCallback::class)('github'))
        ->toThrow(OAuthException::class, OAuthException::emailAlreadyExists()->getMessage());
});

test('the closure wins over a verified claim of the provider', function () {
    $this->createUser(['email' => 'claim@example.com', 'email_verified_at' => now()]);

    // The provider says the e-mail is verified, the application says it does not trust it.
    $this->mockSocialiteUser('github', ['id' => 'gh-3', 'email' => 'claim@example.com', 'nickname' => 'untrusted', 'email_verified' => true]);

    expect(fn () => app(OAuthCallback::class)('github'))
        ->toThrow(OAuthException::class, OAuthException::emailAlreadyExists()->getMessage());
});

test('the closure wins over an unverified claim of the provider', function () {
    $existing = $this->createUser(['email' => 'trusting@example.com', 'email_verified_at' => now()]);

    $this->mockSocialiteUser('github', ['id' => 'gh-4', 'email' => 'trusting@example.com', 'nickname' => 'trusted', 'email_verified' => false]);

    expect(app(OAuthCallback::class)('github'))->toEqual(PostAuthenticationFlowResult::authenticated());
    expect(Guardian::user()->is($existing))->toBeTrue();
});

test('the closure returning null leaves it to the claims of the provider', function (bool $claim) {
    $this->app['config']->set('services.google', ['client_id' => 'id', 'client_secret' => 'secret']);
    OAuthPlugin::get()->configure(providers: ['google'], emailVerifiedUsing: fn ($user, array $raw, string $provider) => $provider === 'github' ? true : null);
    $this->mockSocialiteUser('google', ['id' => 'go-1', 'email' => 'null@example.com', 'email_verified' => $claim]);

    rescue(fn () => app(OAuthCallback::class)('google'), report: false);

    expect(Guardian::isAuthenticated())->toBe($claim);
})->with([true, false]);
