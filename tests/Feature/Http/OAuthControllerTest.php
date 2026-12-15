<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\Http;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Tests\Feature\OAuth\Concerns\MocksSocialite;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Exceptions;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Symfony\Component\HttpFoundation\RedirectResponse;

use function Orchestra\Testbench\Pest\defineEnvironment;

uses(MocksSocialite::class);

pest()->group('socialite');

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github'], createUserIfMissing: true))]);
});

test('the redirect sends the user to the provider', function () {
    $driver = \Mockery::mock(Provider::class);
    $driver->shouldReceive('redirect')->andReturn(new RedirectResponse('https://github.test/authorize'));
    Socialite::shouldReceive('driver')->with('github')->andReturn($driver);

    $response = $this->get(OAuthPlugin::get()->getOAuthFeature()->getRedirectUrl('github'));

    $response->assertRedirect('https://github.test/authorize');
});

test('the redirect for a disabled provider redirects to login with errors', function () {
    $response = $this->get('/oauth/gitlab/redirect');

    $response->assertRedirect();
    expect($response->headers->get('Location'))->toContain('/login');
    $response->assertSessionHasErrors('oauth');
});

test('the callback authenticates and responds', function () {
    $driver = \Mockery::mock(Provider::class);
    $driver->shouldReceive('user')->andReturn($this->fakeSocialiteUser(['id' => 'gh-1', 'email' => 'callback@example.com', 'email_verified' => true]));
    Socialite::shouldReceive('driver')->with('github')->andReturn($driver);

    $response = $this->get(OAuthPlugin::get()->getOAuthFeature()->getCallbackUrl('github'));

    $response->assertRedirect();
    expect(Guardian::isAuthenticated())->toBeTrue();
});

test('a logged-in user the fortress keeps out logs in with another account', function () {
    $this->actingAs($this->createUser(['email' => 'kept-out@example.com', 'can_access' => false]));
    $this->mockSocialiteUser('github', ['id' => 'gh-1', 'email' => 'callback@example.com', 'email_verified' => true]);

    $this->get(OAuthPlugin::get()->getOAuthFeature()->getCallbackUrl('github'))->assertSessionHasNoErrors();

    expect(Guardian::user()->email)->toBe('callback@example.com');
});

test('a posted callback is carried to the callback as a navigation', function () {
    $response = $this->post('/oauth/github/callback', ['code' => 'the-code', 'state' => 'the-state', 'user' => '{"name":{"firstName":"Ana"}}']);

    $response->assertStatus(303);
    expect($response->headers->get('Location'))->toBe(
        OAuthPlugin::get()->getOAuthFeature()->getCallbackUrl('github').'?code=the-code&state=the-state&user=%7B%22name%22%3A%7B%22firstName%22%3A%22Ana%22%7D%7D',
    );
});

test('a posted callback neither starts a session nor checks the csrf token', function () {
    // Gives the router the middleware groups, as handling a request does.
    app(Kernel::class);

    $middlewareOf = fn (string $endpoint) => app('router')->gatherRouteMiddleware(
        app('router')->getRoutes()->getByName(OAuthPlugin::get()->getOAuthFeature()->getEndpointName($endpoint)),
    );
    $middleware = $middlewareOf('form-post-callback');

    expect($middlewareOf('callback'))->toContain(StartSession::class);

    expect($middleware)->not->toContain(StartSession::class);
    expect(array_filter($middleware, fn ($name) => is_string($name) && (is_a($name, ValidateCsrfToken::class, true) || is_a($name, 'Illuminate\\Foundation\\Http\\Middleware\\PreventRequestForgery', true))))->toBeEmpty();
});

test('a posted callback for a disabled provider is not found', function () {
    $this->post('/oauth/gitlab/callback', ['code' => 'the-code'])->assertNotFound();
});

test('the callback redirects to login with errors on failure', function () {
    $driver = \Mockery::mock(Provider::class);
    $driver->shouldReceive('user')->andThrow(new \RuntimeException('provider rejected the request'));
    Socialite::shouldReceive('driver')->with('github')->andReturn($driver);

    $response = $this->get(OAuthPlugin::get()->getOAuthFeature()->getCallbackUrl('github'));

    $response->assertRedirect();
    expect($response->headers->get('Location'))->toContain('/login');
    $response->assertSessionHasErrors('oauth');
});

test('an unexpected failure of the provider is reported', function () {
    Exceptions::fake();

    $driver = \Mockery::mock(Provider::class);
    $driver->shouldReceive('user')->andThrow(new \RuntimeException('provider rejected the request'));
    Socialite::shouldReceive('driver')->with('github')->andReturn($driver);

    $this->get(OAuthPlugin::get()->getOAuthFeature()->getCallbackUrl('github'))->assertSessionHasErrors('oauth');

    Exceptions::assertReported(\RuntimeException::class);
});

test('a user who cancels on the provider is sent back without a report', function () {
    Exceptions::fake();

    $driver = \Mockery::mock(Provider::class);
    $driver->shouldNotReceive('user');
    Socialite::shouldReceive('driver')->with('github')->andReturn($driver);

    $response = $this->get(OAuthPlugin::get()->getOAuthFeature()->getCallbackUrl('github').'?error=access_denied&state=abc');

    expect($response->headers->get('Location'))->toContain('/login');
    $response->assertSessionHasErrors('oauth');
    Exceptions::assertNothingReported();
});

test('a stale state is not reported', function () {
    Exceptions::fake();

    $driver = \Mockery::mock(Provider::class);
    $driver->shouldReceive('user')->andThrow(new InvalidStateException);
    Socialite::shouldReceive('driver')->with('github')->andReturn($driver);

    $this->get(OAuthPlugin::get()->getOAuthFeature()->getCallbackUrl('github'))->assertSessionHasErrors('oauth');

    Exceptions::assertNothingReported();
});
