<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\Framework\Inertia;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Testing\Fixtures\User;
use Datalogix\GuardianOAuth\Framework\Inertia\Controllers\OAuthConnectionsController;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthIdentities;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Mockery;
use Symfony\Component\HttpFoundation\RedirectResponse;

use function Orchestra\Testbench\Pest\defineEnvironment;

pest()->group('socialite');

defineEnvironment(function ($app) {
    $app['config']->set('services.google', ['client_id' => 'test-google-client-id', 'client_secret' => 'test-google-client-secret']);

    $this->withFortresses(fn (): array => [Fortress::make()->inertia()->basic()->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github'], oauthConnections: true))->default()]);
});

function loginWithGitHub(): User
{
    $user = test()->createUser();
    app(OAuthIdentities::class)->link(Guardian::getCurrentOrDefaultFortress(), $user, 'github', 'gh-1', 'me@github.test');
    test()->actingAs($user);

    return $user;
}

it('renders the connections', function () {
    loginWithGitHub();

    $this->assertInertiaPage($this->inertiaGet('/account/connections'), 'Guardian/OAuthConnections', [
        'connections.0.provider' => 'github',
        'connections.0.label' => 'GitHub',
        'connections.0.linked' => true,
        'connections.0.email' => 'me@github.test',
        'connections.0.linkUrl' => url('/account/connections/github/link'),
        'connections.0.unlinkUrl' => url('/account/connections/github'),
    ]);
});

test('linking sends the browser to the provider', function () {
    $this->actingAs($this->createUser());
    Guardian::markPasswordConfirmed();
    $driver = Mockery::mock(Provider::class);
    $driver->shouldReceive('redirect')->andReturn(new RedirectResponse('https://github.test/authorize'));
    Socialite::shouldReceive('driver')->andReturn($driver);

    $this->inertiaPost('/account/connections/github/link')
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location', 'https://github.test/authorize');
});

test('confirming with a provider sends the browser to it', function () {
    loginWithGitHub();
    $driver = Mockery::mock(Provider::class);
    $driver->shouldReceive('redirect')->andReturn(new RedirectResponse('https://github.test/authorize'));
    Socialite::shouldReceive('driver')->andReturn($driver);

    $this->assertInertiaPage($this->inertiaGet('/confirm-password'), 'Guardian/ConfirmPassword', [
        'oauthProviders.0.url' => url('/oauth/github/confirm'),
        'oauthProviders.0.method' => 'post',
    ]);
    $this->inertiaPost('/oauth/github/confirm')
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location', 'https://github.test/authorize');
});

test('unlink removes the account', function () {
    $user = loginWithGitHub();
    Guardian::markPasswordConfirmed();

    $this->inertiaDelete('/account/connections/github')
        ->assertRedirect(url('/account/connections'))
        ->assertSessionHas('status');

    expect(app(OAuthIdentities::class)->linkedTo(Guardian::getCurrentOrDefaultFortress(), $user))->toBe([]);
});

test('unlink asks for the password first', function () {
    loginWithGitHub();

    $this->inertiaDelete('/account/connections/github')->assertRedirect(url('/confirm-password'));
});

test('unlinking a provider that is not linked goes back', function () {
    $this->actingAs($this->createUser());
    Guardian::markPasswordConfirmed();

    $this->from('/account/connections')->inertiaDelete('/account/connections/github')->assertRedirect(url('/account/connections'))->assertSessionMissing('status');
});

it('unlinks nothing without a logged in user', function () {
    expect(app(OAuthConnectionsController::class)->unlink(request(), 'github')->getTargetUrl())->toBe(url('/'));
});
