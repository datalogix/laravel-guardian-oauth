<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\Http;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianOAuth\Http\Middleware\RestorePostedOAuthCallback;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\PostedOAuthCallbacks;
use Datalogix\GuardianOAuth\Tests\Feature\OAuth\Concerns\MocksSocialite;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Str;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Symfony\Component\HttpFoundation\RedirectResponse;

use function Orchestra\Testbench\Pest\defineEnvironment;

uses(MocksSocialite::class);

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

test('a posted callback is carried to the callback as a navigation, with only a key in its url', function () {
    $response = $this->post('/oauth/github/callback', ['code' => 'the-code', 'state' => 'the-state', 'user' => '{"name":{"firstName":"Ana"}}']);

    $response->assertStatus(303);
    $location = (string) $response->headers->get('Location');
    parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

    expect(Str::before($location, '?'))->toBe(OAuthPlugin::get()->getOAuthFeature()->getCallbackUrl('github'))
        ->and(array_keys($query))->toBe([PostedOAuthCallbacks::QUERY_KEY])
        ->and($location)->not->toContain('the-code')->not->toContain('the-state')->not->toContain('Ana');
});

test('the callback gets what the provider posted', function () {
    $seen = null;
    $driver = \Mockery::mock(Provider::class);
    $driver->shouldReceive('user')->andReturnUsing(function () use (&$seen) {
        $seen = request()->query();

        return $this->fakeSocialiteUser(['id' => 'gh-1', 'email' => 'posted@example.com', 'email_verified' => true]);
    });
    Socialite::shouldReceive('driver')->with('github')->andReturn($driver);

    $location = $this->post('/oauth/github/callback', ['code' => 'the-code', 'state' => 'the-state', 'user' => '{"name":{"firstName":"Ana"}}'])->headers->get('Location');
    $this->get($location)->assertSessionHasNoErrors();

    expect($seen)->toBe(['code' => 'the-code', 'state' => 'the-state', 'user' => '{"name":{"firstName":"Ana"}}'])
        ->and(Guardian::user()->email)->toBe('posted@example.com');
});

test('what the provider posted is used once', function () {
    $driver = \Mockery::mock(Provider::class);
    $driver->shouldReceive('user')->andReturnUsing(fn () => request()->filled('code') ? $this->fakeSocialiteUser(['id' => 'gh-1', 'email' => 'posted@example.com', 'email_verified' => true]) : throw new InvalidStateException);
    Socialite::shouldReceive('driver')->with('github')->andReturn($driver);

    $location = $this->post('/oauth/github/callback', ['code' => 'the-code', 'state' => 'the-state'])->headers->get('Location');
    $this->get($location)->assertSessionHasNoErrors();
    auth()->logout();

    $this->get($location)->assertSessionHasErrors('oauth');
    expect(Guardian::isAuthenticated())->toBeFalse();
});

test('an expired or unknown key fails like a stale state', function (?string $key) {
    Exceptions::fake();
    $seen = null;
    $driver = \Mockery::mock(Provider::class);
    $driver->shouldReceive('user')->andReturnUsing(function () use (&$seen): never {
        $seen = request()->query();

        throw new InvalidStateException;
    });
    Socialite::shouldReceive('driver')->with('github')->andReturn($driver);

    if ($key === null) {
        $location = $this->post('/oauth/github/callback', ['code' => 'the-code', 'state' => 'the-state'])->headers->get('Location');
        $this->travel(PostedOAuthCallbacks::TTL + 1)->seconds();
    } else {
        $location = OAuthPlugin::get()->getOAuthFeature()->getCallbackUrl('github').'?'.Arr::query([PostedOAuthCallbacks::QUERY_KEY => $key, 'code' => 'forged']);
    }

    $this->get($location)->assertSessionHasErrors('oauth');

    expect($seen)->toBe([]);
    Exceptions::assertNothingReported();
})->with(['expired' => [null], 'unknown' => ['unknown-key'], 'empty' => ['']]);

test('a post too large to keep is not kept', function () {
    $response = $this->post('/oauth/github/callback', ['code' => 'the-code', 'state' => 'the-state', 'id_token' => str_repeat('a', PostedOAuthCallbacks::MAX_SIZE)]);

    expect($response->headers->get('Location'))->toBe(OAuthPlugin::get()->getOAuthFeature()->getCallbackUrl('github').'?'.PostedOAuthCallbacks::QUERY_KEY.'=');
});

test('what the provider posted is kept on the cache store of guardian', function () {
    config(['cache.stores.guardian-test' => ['driver' => 'array'], 'guardian.cache_store' => 'guardian-test']);

    $location = $this->post('/oauth/github/callback', ['code' => 'the-code', 'state' => 'the-state'])->headers->get('Location');
    parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
    $cacheKey = 'guardian:oauth:form-post:'.$query[PostedOAuthCallbacks::QUERY_KEY];

    expect(Cache::store('guardian-test')->get($cacheKey))->toBe(['code' => 'the-code', 'state' => 'the-state'])
        ->and(Cache::store()->has($cacheKey))->toBeFalse();
});

test('a callback without a key keeps its query', function () {
    $seen = null;
    $driver = \Mockery::mock(Provider::class);
    $driver->shouldReceive('user')->andReturnUsing(function () use (&$seen) {
        $seen = request()->query();

        return $this->fakeSocialiteUser(['id' => 'gh-1', 'email' => 'callback@example.com', 'email_verified' => true]);
    });
    Socialite::shouldReceive('driver')->with('github')->andReturn($driver);

    $this->get(OAuthPlugin::get()->getOAuthFeature()->getCallbackUrl('github').'?code=the-code&state=the-state');

    expect($seen)->toBe(['code' => 'the-code', 'state' => 'the-state']);
});

test('the callback of every controller gets what the provider posted', function () {
    app(Kernel::class);

    $route = app('router')->getRoutes()->getByName(OAuthPlugin::get()->getOAuthFeature()->getEndpointName('callback'));

    expect(app('router')->gatherRouteMiddleware($route))->toContain(RestorePostedOAuthCallback::class);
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
