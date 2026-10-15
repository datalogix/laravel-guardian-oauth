<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\Framework\Inertia;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthIdentities;
use PHPUnit\Framework\Attributes\Group;

#[Group('inertia')]
#[Group('socialite')]
class OAuthConnectionsControllerTest extends InertiaTestCase
{
    protected function fortresses(): array
    {
        return [Fortress::make()->inertia()->basic()->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github'], connections: true))->default()];
    }

    protected function signInWithGithub()
    {
        $user = $this->createUser();
        app(OAuthIdentities::class)->link(Guardian::getCurrentOrDefaultFortress(), $user, 'github', 'gh-1', 'me@github.test');
        $this->actingAs($user);

        return $user;
    }

    public function test_it_renders_the_connections(): void
    {
        $this->signInWithGithub();

        $this->assertPage($this->inertiaGet('/account/connections'), 'Guardian/OAuthConnections', [
            'connections.0.provider' => 'github',
            'connections.0.label' => 'GitHub',
            'connections.0.linked' => true,
            'connections.0.email' => 'me@github.test',
            'connections.0.linkUrl' => url('/account/connections/github/link'),
            'connections.0.unlinkUrl' => url('/account/connections/github'),
        ]);
    }

    public function test_unlink_removes_the_account(): void
    {
        $user = $this->signInWithGithub();
        Guardian::markPasswordConfirmed();

        $this->inertiaDelete('/account/connections/github')
            ->assertRedirect(url('/account/connections'))
            ->assertSessionHas('status');

        $this->assertSame([], app(OAuthIdentities::class)->linkedTo(Guardian::getCurrentOrDefaultFortress(), $user));
    }

    public function test_unlink_asks_for_the_password_first(): void
    {
        $this->signInWithGithub();

        $this->inertiaDelete('/account/connections/github')->assertRedirect(url('/confirm-password'));
    }

    public function test_unlinking_a_provider_that_is_not_linked_goes_back(): void
    {
        $this->actingAs($this->createUser());
        Guardian::markPasswordConfirmed();

        $this->from('/account/connections')->inertiaDelete('/account/connections/github')->assertRedirect(url('/account/connections'))->assertSessionMissing('status');
    }
}
