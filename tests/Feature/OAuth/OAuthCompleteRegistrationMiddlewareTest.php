<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Flow\LoginAttempt;
use Datalogix\Guardian\Support\Flow\PostAuthenticationFlow;
use Datalogix\Guardian\Testing\Fixtures\Enums\CpfIdentifier;
use Datalogix\GuardianOAuth\OAuthPlugin;

use function Orchestra\Testbench\Pest\defineEnvironment;

pest()->group('socialite');

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->identifierType(CpfIdentifier::Cpf)->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github']))]);
});

function startCompleteRegistrationMiddlewarePending(): void
{
    OAuthPlugin::get()->startPendingOAuthRegistration(
        provider: 'github',
        providerUserId: 'gh-1',
        email: 'pending@example.com',
        name: 'Pending',
        avatar: null,
    );
}

test('the page redirects to login without a pending registration', function () {
    $response = $this->get('/oauth/complete-registration');

    $response->assertRedirect();
    expect($response->headers->get('Location'))->toContain('/login');
});

test('the page is not remembered as the intended url', function () {
    session()->put('url.intended', url('/dashboard'));

    $this->get('/oauth/complete-registration')->assertRedirect();

    expect(session('url.intended'))->toBe(url('/dashboard'));
});

test('the page is accessible with a pending registration', function () {
    startCompleteRegistrationMiddlewarePending();

    $response = $this->get('/oauth/complete-registration');

    $response->assertOk();
});

test('a logged in user is sent home', function () {
    startCompleteRegistrationMiddlewarePending();

    $this->actingAs($this->createUser())->get('/oauth/complete-registration')->assertRedirect(Guardian::getHomeUrl());
});

test('logging in another way drops the pending registration', function () {
    startCompleteRegistrationMiddlewarePending();

    app(PostAuthenticationFlow::class)->handle(new LoginAttempt($this->createUser()));

    expect(OAuthPlugin::get()->hasPendingOAuthRegistration())->toBeFalse();
});
