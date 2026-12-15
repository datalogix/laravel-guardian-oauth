<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianOAuth\Actions\OAuthRedirect;
use Datalogix\GuardianOAuth\Exceptions\OAuthException;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse;

use function Orchestra\Testbench\Pest\defineEnvironment;

pest()->group('socialite');

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github']))]);
});

it('redirects to the provider', function () {
    $mock = \Mockery::mock(Provider::class);
    $mock->shouldReceive('redirect')->andReturn(new RedirectResponse('https://github.test/oauth/authorize'));
    Socialite::shouldReceive('driver')->with('github')->andReturn($mock);

    $response = app(OAuthRedirect::class)('github');

    expect($response->getTargetUrl())->toBe('https://github.test/oauth/authorize');
});

it('throws for a provider that is not enabled', function () {
    expect(fn () => app(OAuthRedirect::class)('gitlab'))
        ->toThrow(OAuthException::class, OAuthException::providerNotEnabled()->getMessage());
});

it('wraps driver failures in an oauth exception', function () {
    Socialite::shouldReceive('driver')->with('github')->andThrow(new \RuntimeException('boom'));

    expect(fn () => app(OAuthRedirect::class)('github'))
        ->toThrow(OAuthException::class, OAuthException::unableToRedirect()->getMessage());
});
