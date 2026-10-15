<?php

namespace Datalogix\GuardianOAuth\Tests\Tallkit;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthIdentities;
use Datalogix\GuardianPluginKit\Testing\Fixtures\User;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Group;

#[Group('tallkit')]
class AccountPagesTest extends TallkitTestCase
{
    protected function fortresses(): array
    {
        return [
            Fortress::make()->product()->default()
                ->emailVerification(isRequired: false)
                ->passwordUpdate()
                ->plugin(OAuthPlugin::make(providers: ['github'], connections: true)),
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
    }

    protected function signIn(array $attributes = []): User
    {
        $user = $this->createUser(['email' => 'me@example.com', 'email_verified_at' => now(), ...$attributes]);
        $this->actingAs($user);

        return $user;
    }

    public function test_update_password_after_confirming_with_a_provider(): void
    {
        $this->signIn();
        Guardian::markPasswordConfirmed(via: 'oauth');

        $this->get('/account/password')->assertOk()->assertDontSee(__('Current password'));
    }

    public function test_confirm_password_offers_the_linked_provider(): void
    {
        $user = $this->signIn();
        app(OAuthIdentities::class)->link(Guardian::getCurrentOrDefaultFortress(), $user, 'github', 'gh-1');

        $this->assertRendersInBothLanguages(fn () => $this->get('/confirm-password'), [
            'Confirm your password',
            'Or confirm with',
        ], same: ['GitHub']);
    }

    public function test_unlinking_a_provider_asks_first(): void
    {
        $user = $this->signIn();
        app(OAuthIdentities::class)->link(Guardian::getCurrentOrDefaultFortress(), $user, 'github', 'gh-1');

        $this->get('/account/connections')->assertSee('wire:confirm="'.e(__('Unlink your :provider account?', ['provider' => 'GitHub'])).'"', false);
    }

    public function test_connected_accounts(): void
    {
        $this->signIn();

        $this->assertRendersInBothLanguages(fn () => $this->get('/account/connections'), [
            'Connected accounts',
            'Not linked',
            'Link account',
        ], same: ['GitHub']);
    }
}
