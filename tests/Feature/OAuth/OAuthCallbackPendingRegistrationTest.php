<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Support\Flow\PostAuthenticationFlowResult;
use Datalogix\Guardian\Testing\Fixtures\Enums\CpfIdentifier;
use Datalogix\GuardianOAuth\Actions\OAuthCallback;
use Datalogix\GuardianOAuth\Exceptions\OAuthException;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Tests\Feature\OAuth\Concerns\MocksSocialite;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;

use function Orchestra\Testbench\Pest\defineEnvironment;

// A CPF cannot come from the provider, so the user finishes the registration first.

pest()->group('socialite');

uses(MocksSocialite::class);

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->identifierType(CpfIdentifier::Cpf)->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github'], createUserIfMissing: true))]);
});

test('a CPF identifier defers to a pending registration instead of creating a user directly', function () {
    $this->mockSocialiteUser('github', ['id' => 'gh-8', 'email' => 'pending@example.com', 'email_verified' => true]);

    $result = app(OAuthCallback::class)('github');

    expect($result)->toEqual(PostAuthenticationFlowResult::pending('oauth-registration'));
    expect(OAuthPlugin::get()->hasPendingOAuthRegistration())->toBeTrue();
    $this->assertDatabaseMissing('users', ['email' => 'pending@example.com']);
    expect(OAuthPlugin::get()->getPendingOAuthRegistrationSession()['access_token'])->toBeNull();
});

test('a registration left by an earlier attempt is not completed by a later callback', function () {
    $driver = \Mockery::mock(Provider::class);
    $driver->shouldReceive('user')->andReturn(
        $this->fakeSocialiteUser(['id' => 'gh-8', 'email' => 'pending@example.com', 'email_verified' => true]),
        // Without an e-mail, this account is neither found nor registered.
        $this->fakeSocialiteUser(['id' => 'gh-9', 'email' => null]),
    );
    Socialite::shouldReceive('driver')->with('github')->andReturn($driver);

    expect(app(OAuthCallback::class)('github'))->toEqual(PostAuthenticationFlowResult::pending('oauth-registration'));

    try {
        app(OAuthCallback::class)('github');
        $this->fail('The callback should have found no account.');
    } catch (OAuthException) {
        expect(OAuthPlugin::get()->hasPendingOAuthRegistration())->toBeFalse();
    }
});
