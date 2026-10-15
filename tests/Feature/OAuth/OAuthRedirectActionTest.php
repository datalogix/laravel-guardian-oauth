<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianOAuth\Actions\OAuthRedirect;
use Datalogix\GuardianOAuth\Exceptions\OAuthException;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Tests\TestCase;
use Datalogix\GuardianPluginKit\Testing\Attributes\WithFortresses;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\HttpFoundation\RedirectResponse;

#[Group('socialite')]
class OAuthRedirectActionTest extends TestCase
{
    protected function fortresses(): array
    {
        return [Fortress::make()->basic()->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github']))];
    }

    public function test_it_redirects_to_the_provider(): void
    {
        $mock = \Mockery::mock(Provider::class);
        $mock->shouldReceive('redirect')->andReturn(new RedirectResponse('https://github.test/oauth/authorize'));
        Socialite::shouldReceive('driver')->with('github')->andReturn($mock);

        $response = app(OAuthRedirect::class)('github');

        $this->assertSame('https://github.test/oauth/authorize', $response->getTargetUrl());
    }

    public function test_it_throws_for_a_provider_that_is_not_enabled(): void
    {
        $this->expectException(OAuthException::class);
        $this->expectExceptionMessage(OAuthException::providerNotEnabled()->getMessage());

        app(OAuthRedirect::class)('gitlab');
    }

    public function test_it_wraps_driver_failures_in_an_oauth_exception(): void
    {
        Socialite::shouldReceive('driver')->with('github')->andThrow(new \RuntimeException('boom'));

        $this->expectException(OAuthException::class);
        $this->expectExceptionMessage(OAuthException::unableToRedirect()->getMessage());

        app(OAuthRedirect::class)('github');
    }

    protected function enablingBitbucket(): array
    {
        // The credentials let the app boot; removing them exercises the runtime check.
        config(['services.bitbucket' => [
            'client_id' => 'temporary',
            'client_secret' => 'temporary',
        ]]);

        return [Fortress::make()->basic()->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['bitbucket']))];
    }

    #[WithFortresses('enablingBitbucket')]
    public function test_it_throws_when_an_enabled_provider_has_no_credentials(): void
    {
        config(['services.bitbucket' => []]);

        $this->expectException(OAuthException::class);
        $this->expectExceptionMessage(OAuthException::providerNotConfigured()->getMessage());

        app(OAuthRedirect::class)('bitbucket');
    }
}
