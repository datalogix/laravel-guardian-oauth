<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\SocialiteDriverResolver;
use Laravel\Socialite\Two\GithubProvider;

use function Orchestra\Testbench\Pest\defineEnvironment;

pest()->group('socialite');

defineEnvironment(function ($app) {
    $app['config']->set('services.github-admin', ['client_id' => 'admin-client-id', 'client_secret' => 'admin-secret', 'redirect' => '/callback']);

    $this->withFortresses(fn (): array => [Fortress::make()->basic()->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: [
        'github',
        'github-admin' => ['driver' => 'github', 'label' => 'GitHub (admin)'],
        'github-inline' => ['driver' => 'github', 'config' => ['client_id' => 'inline-client-id', 'client_secret' => 'inline-secret', 'redirect' => '/callback']],
    ]))]);
});

test('a provider of its own name uses its driver with its config', function () {
    $admin = (new SocialiteDriverResolver)->resolve('github-admin', 'https://app.test/callback');
    $inline = (new SocialiteDriverResolver)->resolve('github-inline', 'https://app.test/callback');
    $github = (new SocialiteDriverResolver)->resolve('github', 'https://app.test/callback');

    $clientId = fn (GithubProvider $driver) => (fn () => $this->clientId)->call($driver);

    expect($admin)->toBeInstanceOf(GithubProvider::class)
        ->and($clientId($admin))->toBe('admin-client-id')
        ->and($clientId($inline))->toBe('inline-client-id')
        ->and($clientId($github))->toBe('test-github-client-id')
        ->and(config('services.github.client_id'))->toBe('test-github-client-id');
});

test('a provider of its own name redirects with its config', function () {
    $this->get('/oauth/github-inline/redirect')->assertRedirectContains('client_id=inline-client-id');
    $this->get('/oauth/github-admin/redirect')->assertRedirectContains('client_id=admin-client-id');
});

test('a provider of its own name is labeled by its label or driver', function () {
    expect(OAuthPlugin::get()->getOAuthProviderLabel('github-admin'))->toBe('GitHub (admin)')
        ->and(OAuthPlugin::get()->getOAuthProviderLabel('github-inline'))->toBe('GitHub');
});
