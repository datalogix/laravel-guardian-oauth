<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthIdentities;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthTokens;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Exceptions;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GithubProvider;
use Mockery;
use RuntimeException;

use function Orchestra\Testbench\Pest\defineEnvironment;

pest()->group('socialite');

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->plugin(OAuthPlugin::make(providers: ['github'], storeTokens: true))]);
});

/**
 * The provider answering a refresh with the given response, or failing with it.
 */
function tokensProviderRefreshing(array|RuntimeException $response): GithubProvider
{
    $driver = new class(new Request, 'client-id', 'secret', '/callback') extends GithubProvider
    {
        public array|RuntimeException $response;

        public array $refreshedWith = [];

        protected function getRefreshTokenResponse($refreshToken)
        {
            $this->refreshedWith[] = $refreshToken;

            if ($this->response instanceof RuntimeException) {
                throw $this->response;
            }

            return $this->response;
        }
    };
    $driver->response = $response;

    Socialite::shouldReceive('driver')->with('github')->andReturn($driver);

    return $driver;
}

function tokensLinkWithTokens($user, ?string $accessToken, ?string $refreshToken, $expiresAt): void
{
    app(OAuthIdentities::class)->link(Guardian::getDefaultFortress(), $user, 'github', 'gh-1', accessToken: $accessToken, refreshToken: $refreshToken, tokenExpiresAt: $expiresAt);
}

function tokensStored($user): array
{
    return app(OAuthIdentities::class)->find(Guardian::getDefaultFortress(), $user, 'github');
}

/**
 * What the request waiting on the lock finds once the one holding it is done.
 */
function tokensRefreshedAfterTheLock($user): ?string
{
    $fortress = Guardian::getDefaultFortress();

    return (fn () => $this->refresh($fortress, $user, 'github'))->call(app(OAuthTokens::class));
}

test('a valid token is given as kept', function () {
    $user = $this->createUser();
    tokensLinkWithTokens($user, 'access', 'refresh', now()->addHour());
    $driver = tokensProviderRefreshing(['access_token' => 'new-access']);

    expect(OAuthPlugin::get()->getOAuthAccessToken($user, 'github'))->toBe('access')
        ->and($driver->refreshedWith)->toBe([]);
});

test('an expired token is renewed and kept', function () {
    $user = $this->createUser();
    tokensLinkWithTokens($user, 'access', 'refresh', now()->subMinute());
    $driver = tokensProviderRefreshing(['access_token' => 'new-access', 'expires_in' => 3600]);

    expect(OAuthPlugin::get()->getOAuthAccessToken($user, 'github'))->toBe('new-access')
        ->and($driver->refreshedWith)->toBe(['refresh']);

    $stored = tokensStored($user);
    expect($stored['access_token'])->toBe('new-access')
        // No new refresh token sent: the one kept still renews it.
        ->and($stored['refresh_token'])->toBe('refresh')
        ->and(now()->addMinutes(59)->lessThan($stored['token_expires_at']))->toBeTrue();
});

test('a token about to expire is renewed', function () {
    $user = $this->createUser();
    tokensLinkWithTokens($user, 'access', 'refresh', now()->addSeconds(30));
    tokensProviderRefreshing(['access_token' => 'new-access']);

    expect(OAuthPlugin::get()->getOAuthAccessToken($user, 'github'))->toBe('new-access');
});

test('a refresh token the provider rotates is kept', function () {
    $user = $this->createUser();
    tokensLinkWithTokens($user, 'access', 'refresh', now()->subMinute());
    tokensProviderRefreshing(['access_token' => 'new-access', 'refresh_token' => 'new-refresh']);

    OAuthPlugin::get()->getOAuthAccessToken($user, 'github');

    expect(tokensStored($user)['refresh_token'])->toBe('new-refresh');
});

test('logging in again without a new refresh token keeps the one stored', function () {
    $user = $this->createUser();
    tokensLinkWithTokens($user, 'access', 'refresh', now()->addHour());
    tokensLinkWithTokens($user, 'new-access', null, now()->addHour());

    expect(tokensStored($user))->toMatchArray(['access_token' => 'new-access', 'refresh_token' => 'refresh']);
});

test('a refresh the provider refuses gives no token', function () {
    Exceptions::fake();
    $user = $this->createUser();
    tokensLinkWithTokens($user, 'access', 'refresh', now()->subMinute());
    tokensProviderRefreshing(new RuntimeException('invalid_grant'));

    expect(OAuthPlugin::get()->getOAuthAccessToken($user, 'github'))->toBeNull()
        ->and(tokensStored($user)['access_token'])->toBe('access');
    Exceptions::assertReported(RuntimeException::class);
});

test('an expired token without a refresh token gives no token', function () {
    $user = $this->createUser();
    tokensLinkWithTokens($user, 'access', null, now()->subMinute());
    $driver = tokensProviderRefreshing(['access_token' => 'new-access']);

    expect(OAuthPlugin::get()->getOAuthAccessToken($user, 'github'))->toBeNull()
        ->and($driver->refreshedWith)->toBe([]);
});

test('without a kept token there is none', function () {
    $user = $this->createUser();

    expect(OAuthPlugin::get()->getOAuthAccessToken($user, 'github'))->toBeNull();

    tokensLinkWithTokens($user, null, null, null);

    expect(OAuthPlugin::get()->getOAuthAccessToken($user, 'github'))->toBeNull();
});

test('a response without an access token gives no token', function () {
    $user = $this->createUser();
    tokensLinkWithTokens($user, 'access', 'refresh', now()->subMinute());
    tokensProviderRefreshing(['access_token' => '']);

    expect(OAuthPlugin::get()->getOAuthAccessToken($user, 'github'))->toBeNull()
        ->and(tokensStored($user)['access_token'])->toBe('access');
});

test('a driver that cannot refresh gives no token', function () {
    $user = $this->createUser();
    tokensLinkWithTokens($user, 'access', 'refresh', now()->subMinute());
    Socialite::shouldReceive('driver')->with('github')->andReturn(Mockery::mock(Provider::class));

    expect(OAuthPlugin::get()->getOAuthAccessToken($user, 'github'))->toBeNull();
});

test('a token renewed while waiting on the lock is given as kept', function () {
    $user = $this->createUser();
    tokensLinkWithTokens($user, 'renewed', 'refresh', now()->addHour());
    $driver = tokensProviderRefreshing(['access_token' => 'new-access']);

    expect(tokensRefreshedAfterTheLock($user))->toBe('renewed')
        ->and($driver->refreshedWith)->toBe([]);
});

test('a provider unlinked while waiting on the lock gives no token', function () {
    expect(tokensRefreshedAfterTheLock($this->createUser()))->toBeNull();
});
