<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthTokenPayload;
use Datalogix\GuardianOAuth\Tests\Feature\OAuth\Concerns\MocksSocialite;
use Laravel\Socialite\Contracts\User as ProviderUser;
use Laravel\Socialite\One\User as OAuthOneUser;
use Laravel\Socialite\Two\User as OAuthTwoUser;

use function Orchestra\Testbench\Pest\defineEnvironment;

uses(MocksSocialite::class);

pest()->group('socialite');

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->plugin(OAuthPlugin::make(providers: ['github']))]);
});

test('nothing is kept unless the fortress stores tokens', function () {
    $payload = (new OAuthTokenPayload)->toStore(Guardian::getDefaultFortress(), $this->fakeSocialiteUser());

    expect($payload)->toBe(['access_token' => null, 'refresh_token' => null, 'token_expires_at' => null]);
});

test('a token the key no longer opens is null', function () {
    expect((new OAuthTokenPayload)->decrypt((new OAuthTokenPayload)->encrypt('secret')))->toBe('secret')
        ->and((new OAuthTokenPayload)->decrypt('not-encrypted'))->toBeNull();
});

it('extracts the payload from an oauth2 user', function () {
    $user = $this->fakeSocialiteUser(['token' => 'access-token', 'refreshToken' => 'refresh-token', 'expiresIn' => 3600]);

    $payload = (new OAuthTokenPayload)->fromProviderUser($user);

    expect($payload['access_token'])->toBe('access-token')
        ->and($payload['refresh_token'])->toBe('refresh-token')
        ->and($payload['token_expires_at'])->not->toBeNull()
        ->and($payload['token_expires_at']->isFuture())->toBeTrue();
});

test('an oauth2 user without tokens gives an empty payload', function () {
    $payload = (new OAuthTokenPayload)->fromProviderUser(new OAuthTwoUser);

    expect($payload)->toBe(['access_token' => null, 'refresh_token' => null, 'token_expires_at' => null]);
});

test('an oauth1 user without a token gives an empty payload', function () {
    $payload = (new OAuthTokenPayload)->fromProviderUser(new OAuthOneUser);

    expect($payload)->toBe(['access_token' => null, 'refresh_token' => null, 'token_expires_at' => null]);
});

it('extracts the payload from an oauth1 user', function () {
    $user = (new OAuthOneUser)->setToken('token-value', 'token-secret');

    $payload = (new OAuthTokenPayload)->fromProviderUser($user);

    expect($payload['access_token'])->toBe('token-value')
        ->and($payload['refresh_token'])->toBeNull()
        ->and($payload['token_expires_at'])->toBeNull();
});

it('returns an empty payload for an unrecognized provider user type', function () {
    $user = new class implements ProviderUser
    {
        public function getId(): void {}

        public function getNickname(): void {}

        public function getName(): void {}

        public function getEmail(): void {}

        public function getAvatar(): void {}
    };

    $payload = (new OAuthTokenPayload)->fromProviderUser($user);

    expect($payload)->toBe(['access_token' => null, 'refresh_token' => null, 'token_expires_at' => null]);
});
