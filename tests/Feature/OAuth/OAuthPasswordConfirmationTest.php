<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Testing\Fixtures\User;
use Datalogix\GuardianOAuth\Actions\ConfirmPasswordWithOAuth;
use Datalogix\GuardianOAuth\Exceptions\OAuthException;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthIdentities;
use Datalogix\GuardianOAuth\Tests\Feature\OAuth\Concerns\MocksSocialite;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse;

use function Orchestra\Testbench\Pest\defineEnvironment;

uses(MocksSocialite::class);

pest()->group('socialite');

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github']))]);
});

function loginLinkedForPasswordConfirmation(string $providerUserId = 'gh-1'): User
{
    $user = test()->createUser();
    app(OAuthIdentities::class)->link(Guardian::getCurrentOrDefaultFortress(), $user, 'github', $providerUserId);
    test()->actingAs($user);

    return $user;
}

/**
 * Sends the user to the provider, which then answers the callback as the given account.
 */
function goToTheProviderForPasswordConfirmation(string $providerUserId): void
{
    $driver = \Mockery::mock(Provider::class);
    $driver->shouldReceive('redirect')->andReturn(new RedirectResponse('https://github.test/authorize'));
    $driver->shouldReceive('user')->andReturn(test()->fakeSocialiteUser(['id' => $providerUserId]));
    Socialite::shouldReceive('driver')->andReturn($driver);

    test()->post(OAuthPlugin::get()->getOAuthFeature()->getConfirmUrl('github'))->assertRedirect('https://github.test/authorize');
}

test('the confirmation page offers the linked providers', function () {
    loginLinkedForPasswordConfirmation();

    $this->get('/confirm-password')->assertOk()->assertSee(OAuthPlugin::get()->getOAuthFeature()->getConfirmUrl('github'));
})->group('livewire');

test('the confirmation page offers no provider the user did not link', function () {
    $this->actingAs($this->createUser());

    $this->get('/confirm-password')->assertOk()->assertDontSee('/oauth/github/confirm');
});

test('only a post with the csrf token starts a confirmation', function () {
    // Gives the router the middleware groups, as handling a request does.
    app(Kernel::class);
    loginLinkedForPasswordConfirmation();

    $this->get(OAuthPlugin::get()->getOAuthFeature()->getConfirmUrl('github'))->assertMethodNotAllowed();
    expect(OAuthPlugin::get()->getPendingOAuthReturn())->toBeNull();

    $route = app('router')->getRoutes()->getByName(OAuthPlugin::get()->getOAuthFeature()->getEndpointName('confirm'));
    expect($route->methods())->toBe(['POST'])
        ->and(array_filter(app('router')->gatherRouteMiddleware($route), fn ($name) => is_string($name) && (is_a($name, ValidateCsrfToken::class, true) || is_a($name, 'Illuminate\\Foundation\\Http\\Middleware\\PreventRequestForgery', true))))->not->toBeEmpty();
});

test('logging in again with the linked account confirms the password', function () {
    loginLinkedForPasswordConfirmation('gh-1');
    session()->put('url.intended', url('/dashboard'));
    goToTheProviderForPasswordConfirmation('gh-1');

    $this->get(OAuthPlugin::get()->getOAuthFeature()->getCallbackUrl('github'))->assertRedirect(url('/dashboard'));

    expect(Guardian::passwordWasRecentlyConfirmed())->toBeTrue()
        ->and(Guardian::passwordConfirmationMethod())->toBe('oauth');
});

test('a requirement the user has not met does not stop the confirmation its page may ask for', function () {
    Guardian::getCurrentOrDefaultFortress()->authenticatedRequirement('terms', fn (): bool => true, fn (): string => url('/terms'));
    loginLinkedForPasswordConfirmation('gh-1');
    goToTheProviderForPasswordConfirmation('gh-1');

    $this->get(OAuthPlugin::get()->getOAuthFeature()->getCallbackUrl('github'));

    expect(Guardian::passwordConfirmationMethod())->toBe('oauth');
});

test('another account of the provider confirms nothing', function () {
    loginLinkedForPasswordConfirmation('gh-1');
    goToTheProviderForPasswordConfirmation('gh-other');

    $this->get(OAuthPlugin::get()->getOAuthFeature()->getCallbackUrl('github'))
        ->assertRedirect(url('/confirm-password'))
        ->assertSessionHasErrors('oauth');

    expect(Guardian::passwordWasRecentlyConfirmed())->toBeFalse();
});

test('a provider the user did not link cannot be used', function () {
    $this->actingAs($this->createUser());

    $this->post(OAuthPlugin::get()->getOAuthFeature()->getConfirmUrl('github'))
        ->assertRedirect(url('/confirm-password'))
        ->assertSessionHasErrors('oauth');
});

test('a failing provider confirms nothing', function () {
    loginLinkedForPasswordConfirmation('gh-1');
    $driver = \Mockery::mock(Provider::class);
    $driver->shouldReceive('redirect')->andReturn(new RedirectResponse('https://github.test/authorize'));
    $driver->shouldReceive('user')->andThrow(new \RuntimeException('provider rejected the request'));
    Socialite::shouldReceive('driver')->andReturn($driver);

    $this->post(OAuthPlugin::get()->getOAuthFeature()->getConfirmUrl('github'));
    $this->get(OAuthPlugin::get()->getOAuthFeature()->getCallbackUrl('github'))->assertSessionHasErrors('oauth');

    expect(Guardian::passwordWasRecentlyConfirmed())->toBeFalse();
});

test('a confirmation nobody started confirms nothing', function () {
    loginLinkedForPasswordConfirmation('gh-1');
    OAuthPlugin::get()->startPendingOAuthReturn('link', Guardian::user(), 'github');
    $this->mockSocialiteUser('github', ['id' => 'gh-1']);

    // A pending link is not a pending confirmation.
    $this->get(OAuthPlugin::get()->getOAuthFeature()->getCallbackUrl('github'));

    expect(Guardian::passwordWasRecentlyConfirmed())->toBeFalse();
});

test('a provider that fails to redirect sends back to the confirmation', function () {
    loginLinkedForPasswordConfirmation();
    $driver = \Mockery::mock(Provider::class);
    $driver->shouldReceive('redirect')->andThrow(new \RuntimeException('provider is down'));
    Socialite::shouldReceive('driver')->andReturn($driver);

    $this->post(OAuthPlugin::get()->getOAuthFeature()->getConfirmUrl('github'))
        ->assertRedirect(url('/confirm-password'))
        ->assertSessionHasErrors('oauth');
});

test('a return never started confirms nothing', function () {
    $user = loginLinkedForPasswordConfirmation('gh-1');

    expect(fn () => app(ConfirmPasswordWithOAuth::class)($user, 'github'))
        ->toThrow(OAuthException::class, OAuthException::returnNotPending()->getMessage());
});
