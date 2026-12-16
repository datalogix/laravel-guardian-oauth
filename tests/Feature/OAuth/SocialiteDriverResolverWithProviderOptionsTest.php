<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\SocialiteDriverResolver;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function ($app) {
    $app['config']->set('services.google', ['client_id' => 'test-google-client-id', 'client_secret' => 'test-google-client-secret']);
    $app['config']->set('services.microsoft', ['client_id' => 'test-microsoft-client-id', 'client_secret' => 'test-microsoft-client-secret']);
    $app['config']->set('services.microsoft-quiet', ['client_id' => 'test-microsoft-client-id', 'client_secret' => 'test-microsoft-client-secret']);

    $this->withFortresses(fn (): array => [Fortress::make()->basic()->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: [
        'GitHub' => ['scopes' => ['read:org'], 'with' => ['allow_signup' => 'false', 'prompt' => 'select_account'], 'reauthenticate' => ['prompt' => 'login']],
        'google',
        'microsoft',
        'microsoft-quiet' => ['driver' => 'microsoft', 'reauthenticate' => []],
    ]))]);
});

test('the scopes and parameters of a provider are sent on its redirect', function () {
    expect(OAuthPlugin::get()->getOAuthProviders())->toBe(['github', 'google', 'microsoft', 'microsoft-quiet']);

    $driver = \Mockery::mock(AbstractProvider::class);
    $driver->shouldReceive('redirectUrl')->andReturnSelf();
    $driver->shouldReceive('enablePKCE')->andReturnSelf();
    $driver->shouldReceive('scopes')->once()->with(['read:org'])->andReturnSelf();
    $driver->shouldReceive('with')->once()->with(['allow_signup' => 'false', 'prompt' => 'select_account'])->andReturnSelf();
    Socialite::shouldReceive('driver')->with('github')->andReturn($driver);

    (new SocialiteDriverResolver)->resolve('github', 'https://app.test/callback');
});

test('a provider without options keeps those of its driver', function () {
    $driver = \Mockery::mock(AbstractProvider::class);
    $driver->shouldReceive('redirectUrl')->andReturnSelf();
    $driver->shouldReceive('enablePKCE')->andReturnSelf();
    $driver->shouldNotReceive('scopes');
    $driver->shouldNotReceive('with');
    Socialite::shouldReceive('driver')->with('google')->andReturn($driver);

    (new SocialiteDriverResolver)->resolve('google', 'https://app.test/callback');

    expect(OAuthPlugin::get()->getOAuthProviderOptions('google'))
        ->toBe(['scopes' => [], 'with' => [], 'driver' => 'google', 'config' => 'services.google', 'label' => null, 'reauthenticate' => []]);
});

test('confirming the password adds the reauthentication parameters to the others', function () {
    $driver = \Mockery::mock(AbstractProvider::class);
    $driver->shouldReceive('redirectUrl')->andReturnSelf();
    $driver->shouldReceive('enablePKCE')->andReturnSelf();
    $driver->shouldReceive('scopes')->andReturnSelf();
    $driver->shouldReceive('with')->once()->with(['allow_signup' => 'false', 'prompt' => 'login'])->andReturnSelf();
    Socialite::shouldReceive('driver')->with('github')->andReturn($driver);

    (new SocialiteDriverResolver)->resolve('github', 'https://app.test/callback', reauthenticate: true);
});

test('the drivers of providers known to accept it ask for a new authentication by default', function () {
    expect(OAuthPlugin::get()->getOAuthProviderOptions('microsoft')['reauthenticate'])->toBe(['prompt' => 'login', 'max_age' => '0'])
        ->and(OAuthPlugin::get()->getOAuthProviderOptions('google')['reauthenticate'])->toBe([])
        ->and(OAuthPlugin::get()->getOAuthProviderOptions('microsoft-quiet')['reauthenticate'])->toBe([]);
});

test('a provider without reauthentication parameters keeps its own on a confirmation', function () {
    $driver = \Mockery::mock(AbstractProvider::class);
    $driver->shouldReceive('redirectUrl')->andReturnSelf();
    $driver->shouldReceive('enablePKCE')->andReturnSelf();
    $driver->shouldNotReceive('with');
    Socialite::shouldReceive('driver')->with('google')->andReturn($driver);

    (new SocialiteDriverResolver)->resolve('google', 'https://app.test/callback', reauthenticate: true);
});
