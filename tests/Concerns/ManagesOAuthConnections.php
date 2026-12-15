<?php

namespace Datalogix\GuardianOAuth\Tests\Concerns;

use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Testing\Fixtures\User;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthIdentities;
use Datalogix\GuardianOAuth\Tests\Feature\OAuth\Concerns\MocksSocialite;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Mockery;
use Symfony\Component\HttpFoundation\RedirectResponse;

/**
 * The tests of the connections page: a user who links and unlinks the accounts of the providers.
 */
trait ManagesOAuthConnections
{
    use MocksSocialite;

    protected function loggedInAndConfirmed(): User
    {
        $user = $this->createUser();
        $this->actingAs($user);
        Guardian::markPasswordConfirmed();

        return $user;
    }

    /**
     * Sends the user to the provider, which then answers the callback as the given account.
     */
    protected function startLinking(string $provider = 'github', array $account = []): void
    {
        $driver = Mockery::mock(Provider::class);
        $driver->shouldReceive('redirect')->andReturn(new RedirectResponse('https://github.test/authorize'));
        $driver->shouldReceive('user')->andReturn($this->fakeSocialiteUser($account));
        Socialite::shouldReceive('driver')->andReturn($driver);

        $this->post(OAuthPlugin::get()->getOAuthConnectionsFeature()->getLinkUrl($provider))->assertRedirect('https://github.test/authorize');
    }

    protected function link($user, string $provider, string $providerUserId): void
    {
        app(OAuthIdentities::class)->link(Guardian::getCurrentOrDefaultFortress(), $user, $provider, $providerUserId);
    }
}
