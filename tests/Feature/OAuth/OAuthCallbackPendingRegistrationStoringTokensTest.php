<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Support\Flow\PostAuthenticationFlowResult;
use Datalogix\Guardian\Testing\Fixtures\Enums\CpfIdentifier;
use Datalogix\GuardianOAuth\Actions\OAuthCallback;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Tests\Feature\OAuth\Concerns\MocksSocialite;

use function Orchestra\Testbench\Pest\defineEnvironment;

// A CPF cannot come from the provider, so the user finishes the registration first.

pest()->group('socialite');

uses(MocksSocialite::class);

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->identifierType(CpfIdentifier::Cpf)->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github'], createUserIfMissing: true, storeTokens: true))]);
});

test('a pending registration captures the OAuth tokens for later linking', function () {
    $this->mockSocialiteUser('github', [
        'id' => 'gh-1',
        'email' => 'pending@example.com',
        'email_verified' => true,
        'token' => 'access-token-value',
        'refreshToken' => 'refresh-token-value',
        'expiresIn' => 3600,
    ]);

    $result = app(OAuthCallback::class)('github');

    expect($result)->toEqual(PostAuthenticationFlowResult::pending('oauth-registration'));

    $session = OAuthPlugin::get()->getPendingOAuthRegistrationSession();
    expect($session['access_token'])->toBe('access-token-value');
    expect($session['refresh_token'])->toBe('refresh-token-value');
    expect($session['token_expires_at'])->not->toBeNull();
});
