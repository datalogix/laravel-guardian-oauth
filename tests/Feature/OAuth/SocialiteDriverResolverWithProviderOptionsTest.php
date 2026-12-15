<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\SocialiteDriverResolver;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;

use function Orchestra\Testbench\Pest\defineEnvironment;

pest()->group('socialite');

defineEnvironment(function ($app) {
    $app['config']->set('services.google', ['client_id' => 'test-google-client-id', 'client_secret' => 'test-google-client-secret']);

    $this->withFortresses(fn (): array => [Fortress::make()->basic()->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: [
        'GitHub' => ['scopes' => ['read:org'], 'with' => ['allow_signup' => 'false']],
        'google',
    ]))]);
});

test('the scopes and parameters of a provider are sent on its redirect', function () {
    expect(OAuthPlugin::get()->getOAuthProviders())->toBe(['github', 'google']);

    $driver = \Mockery::mock(AbstractProvider::class);
    $driver->shouldReceive('redirectUrl')->andReturnSelf();
    $driver->shouldReceive('enablePKCE')->andReturnSelf();
    $driver->shouldReceive('scopes')->once()->with(['read:org'])->andReturnSelf();
    $driver->shouldReceive('with')->once()->with(['allow_signup' => 'false'])->andReturnSelf();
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
        ->toBe(['scopes' => [], 'with' => [], 'driver' => 'google', 'config' => 'services.google', 'label' => null]);
});
