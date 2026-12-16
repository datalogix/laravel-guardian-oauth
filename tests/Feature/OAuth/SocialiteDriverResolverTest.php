<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\SocialiteDriverResolver;
use InvalidArgumentException;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function ($app) {
    $app['config']->set('services.google', ['client_id' => 'test-google-client-id', 'client_secret' => 'test-google-client-secret']);
    $app['config']->set('services.github-admin', ['client_id' => 'admin-client-id', 'client_secret' => 'admin-secret', 'redirect' => '/callback']);

    $this->withFortresses(fn (): array => [Fortress::make()->basic()->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github']))]);
});

it('sets the callback url on the driver', function () {
    $driver = \Mockery::mock(AbstractProvider::class);
    $driver->shouldReceive('redirectUrl')->once()->with('https://app.test/callback')->andReturnSelf();
    $driver->shouldReceive('enablePKCE')->andReturnSelf();
    Socialite::shouldReceive('driver')->with('github')->andReturn($driver);

    $resolved = (new SocialiteDriverResolver)->resolve('github', 'https://app.test/callback');

    expect($resolved)->toBe($driver);
});

it('enables pkce on the driver', function () {
    $driver = \Mockery::mock(AbstractProvider::class);
    $driver->shouldReceive('redirectUrl')->andReturnSelf();
    $driver->shouldReceive('enablePKCE')->once()->andReturnSelf();
    $driver->shouldNotReceive('stateless');
    Socialite::shouldReceive('driver')->with('github')->andReturn($driver);

    $resolved = (new SocialiteDriverResolver)->resolve('github', 'https://app.test/callback');

    expect($resolved)->toBe($driver);
});

test('invalid options of a provider are refused', function (array $providers, string $message) {
    expect(fn () => Fortress::make()->plugin(OAuthPlugin::make(providers: $providers)))
        ->toThrow(InvalidArgumentException::class, $message);
})->with([
    'an unknown option' => [['github' => ['scope' => ['user']]], 'with [scopes], [with], [driver], [config], [label] and [reauthenticate]'],
    'a blank driver' => [['github' => ['driver' => '']], 'name of a Socialite driver'],
    'a config of another type' => [['github' => ['config' => 1]], 'configuration key or an array'],
    'a blank label' => [['github' => ['label' => '']], 'must be a string'],
    'scopes by name' => [['github' => ['scopes' => ['a' => 'user']]], 'list of strings'],
    'a blank scope' => [['github' => ['scopes' => ['']]], 'list of strings'],
    'parameters without names' => [['github' => ['with' => ['value']]], 'parameters by name'],
    'reauthentication parameters without names' => [['github' => ['reauthenticate' => ['login']]], '[reauthenticate] of the OAuth provider [github] must be an array of parameters by name'],
    'reauthentication parameters of another type' => [['github' => ['reauthenticate' => true]], '[reauthenticate] of the OAuth provider [github] must be an array of parameters by name'],
]);
