<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthIdentities;
use Datalogix\GuardianOAuth\Tests\Feature\OAuth\Concerns\MocksSocialite;
use Datalogix\GuardianOAuth\Tests\TestCase;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\HttpFoundation\RedirectResponse;

#[Group('socialite')]
class OAuthPasswordConfirmationTest extends TestCase
{
    use MocksSocialite;

    protected function fortresses(): array
    {
        return [Fortress::make()->basic()->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github']))];
    }

    protected function signInLinkedTo(string $providerUserId = 'gh-1')
    {
        $user = $this->createUser();
        app(OAuthIdentities::class)->link(Guardian::getCurrentOrDefaultFortress(), $user, 'github', $providerUserId);
        $this->actingAs($user);

        return $user;
    }

    /**
     * Sends the user to the provider, which then answers the callback as the given account.
     */
    protected function goToTheProvider(string $providerUserId): void
    {
        $driver = \Mockery::mock(Provider::class);
        $driver->shouldReceive('redirect')->andReturn(new RedirectResponse('https://github.test/authorize'));
        $driver->shouldReceive('user')->andReturn($this->fakeSocialiteUser(['id' => $providerUserId]));
        Socialite::shouldReceive('driver')->andReturn($driver);

        $this->get(OAuthPlugin::get()->getOAuthFeature()->getConfirmUrl('github'))->assertRedirect('https://github.test/authorize');
    }

    public function test_the_confirmation_page_offers_the_linked_providers(): void
    {
        $this->signInLinkedTo();

        $this->get('/confirm-password')->assertOk()->assertSee(OAuthPlugin::get()->getOAuthFeature()->getConfirmUrl('github'));
    }

    public function test_the_confirmation_page_offers_no_provider_the_user_did_not_link(): void
    {
        $this->actingAs($this->createUser());

        $this->get('/confirm-password')->assertOk()->assertDontSee('/oauth/github/confirm');
    }

    public function test_signing_in_again_with_the_linked_account_confirms_the_password(): void
    {
        $this->signInLinkedTo('gh-1');
        session()->put('url.intended', url('/dashboard'));
        $this->goToTheProvider('gh-1');

        $this->get(OAuthPlugin::get()->getOAuthFeature()->getCallbackUrl('github'))->assertRedirect(url('/dashboard'));

        $this->assertTrue(Guardian::passwordWasRecentlyConfirmed());
        $this->assertSame('oauth', Guardian::passwordConfirmedVia());
    }

    public function test_another_account_of_the_provider_confirms_nothing(): void
    {
        $this->signInLinkedTo('gh-1');
        $this->goToTheProvider('gh-other');

        $this->get(OAuthPlugin::get()->getOAuthFeature()->getCallbackUrl('github'))
            ->assertRedirect(url('/confirm-password'))
            ->assertSessionHasErrors('oauth');

        $this->assertFalse(Guardian::passwordWasRecentlyConfirmed());
    }

    public function test_a_provider_the_user_did_not_link_cannot_be_used(): void
    {
        $this->actingAs($this->createUser());

        $this->get(OAuthPlugin::get()->getOAuthFeature()->getConfirmUrl('github'))
            ->assertRedirect(url('/confirm-password'))
            ->assertSessionHasErrors('oauth');
    }

    public function test_a_failing_provider_confirms_nothing(): void
    {
        $this->signInLinkedTo('gh-1');
        $driver = \Mockery::mock(Provider::class);
        $driver->shouldReceive('redirect')->andReturn(new RedirectResponse('https://github.test/authorize'));
        $driver->shouldReceive('user')->andThrow(new \RuntimeException('provider rejected the request'));
        Socialite::shouldReceive('driver')->andReturn($driver);

        $this->get(OAuthPlugin::get()->getOAuthFeature()->getConfirmUrl('github'));
        $this->get(OAuthPlugin::get()->getOAuthFeature()->getCallbackUrl('github'))->assertSessionHasErrors('oauth');

        $this->assertFalse(Guardian::passwordWasRecentlyConfirmed());
    }

    public function test_a_confirmation_nobody_started_confirms_nothing(): void
    {
        $this->signInLinkedTo('gh-1');
        OAuthPlugin::get()->startPendingOAuthReturn('link', Guardian::user(), 'github');
        $this->mockSocialiteUser('github', ['id' => 'gh-1']);

        // A pending link is not a pending confirmation.
        $this->get(OAuthPlugin::get()->getOAuthFeature()->getCallbackUrl('github'));

        $this->assertFalse(Guardian::passwordWasRecentlyConfirmed());
    }

    public function test_a_provider_that_fails_to_redirect_sends_back_to_the_confirmation(): void
    {
        $this->signInLinkedTo();
        $driver = \Mockery::mock(Provider::class);
        $driver->shouldReceive('redirect')->andThrow(new \RuntimeException('provider is down'));
        Socialite::shouldReceive('driver')->andReturn($driver);

        $this->get(OAuthPlugin::get()->getOAuthFeature()->getConfirmUrl('github'))
            ->assertRedirect(url('/confirm-password'))
            ->assertSessionHasErrors('oauth');
    }
}
