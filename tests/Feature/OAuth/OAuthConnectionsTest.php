<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Events\AccountEventRecorded;
use Datalogix\Guardian\Exceptions\PasswordConfirmationException;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianOAuth\Actions\UnlinkOAuthProvider;
use Datalogix\GuardianOAuth\Enums\OAuthAccountEvent;
use Datalogix\GuardianOAuth\Exceptions\OAuthException;
use Datalogix\GuardianOAuth\Framework\Livewire\Pages\OAuthConnections;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthIdentities;
use Datalogix\GuardianOAuth\Tests\Feature\OAuth\Concerns\MocksSocialite;
use Datalogix\GuardianOAuth\Tests\Fixtures\RedirectIfTermsNotAccepted;
use Datalogix\GuardianOAuth\Tests\TestCase;
use Datalogix\GuardianPluginKit\Testing\Attributes\WithFortresses;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\HttpFoundation\RedirectResponse;

#[Group('socialite')]
class OAuthConnectionsTest extends TestCase
{
    use MocksSocialite;

    protected function getEnvironmentSetUp($app): void
    {
        parent::getEnvironmentSetUp($app);

        $app['config']->set('services.google', ['client_id' => 'test-google-client-id', 'client_secret' => 'test-google-client-secret']);
    }

    protected function fortresses(): array
    {
        return [Fortress::make()->basic()->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github', 'google'], connections: true))];
    }

    protected function withTermsToAccept(): array
    {
        return [Fortress::make()->basic()->emailVerification(isRequired: false)->authenticatedRouteMiddleware([RedirectIfTermsNotAccepted::class])->plugin(OAuthPlugin::make(providers: ['github'], connections: true))];
    }

    protected function withoutPasswordReset(): array
    {
        return [Fortress::make()->basic()->passwordReset(false)->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github'], connections: true))];
    }

    protected function withoutDatabaseTransactions(): array
    {
        return [Fortress::make()->basic()->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github', 'google'], connections: true))->databaseTransactions(false)];
    }

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([AccountEventRecorded::class]);
    }

    protected function signedInAndConfirmed()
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
        $driver = \Mockery::mock(Provider::class);
        $driver->shouldReceive('redirect')->andReturn(new RedirectResponse('https://github.test/authorize'));
        $driver->shouldReceive('user')->andReturn($this->fakeSocialiteUser($account));
        Socialite::shouldReceive('driver')->andReturn($driver);

        $this->get(OAuthPlugin::get()->getOAuthConnectionsFeature()->getLinkUrl($provider))->assertRedirect('https://github.test/authorize');
    }

    protected function link($user, string $provider, string $providerUserId): void
    {
        app(OAuthIdentities::class)->link(Guardian::getCurrentOrDefaultFortress(), $user, $provider, $providerUserId);
    }

    public function test_the_page_lists_the_providers_and_which_are_linked(): void
    {
        $user = $this->createUser();
        $this->link($user, 'github', 'gh-1');

        $this->actingAs($user)->get('/account/connections')
            ->assertOk()
            ->assertSee('github:linked')
            ->assertSee('google:not linked');
    }

    public function test_the_page_is_for_signed_in_users(): void
    {
        $this->get('/account/connections')->assertRedirect(url('/login'));
    }

    public function test_linking_asks_for_the_password_first(): void
    {
        $this->actingAs($this->createUser());

        $this->get(OAuthPlugin::get()->getOAuthConnectionsFeature()->getLinkUrl('github'))->assertRedirect(url('/confirm-password'));
        $this->assertSame(OAuthPlugin::get()->getOAuthConnectionsFeature()->getLinkUrl('github'), session('url.intended'));
    }

    public function test_the_callback_links_the_account_of_the_provider(): void
    {
        $user = $this->signedInAndConfirmed();
        $this->startLinking(account: ['id' => 'gh-42', 'email' => 'someone@github.test']);

        $this->get(OAuthPlugin::get()->getOAuthFeature()->getCallbackUrl('github'))
            ->assertRedirect(url('/account/connections'));

        $this->assertArrayHasKey('github', app(OAuthIdentities::class)->linkedTo(Guardian::getCurrentOrDefaultFortress(), $user));
        $this->assertAuthenticatedAs($user);
        Event::assertDispatched(AccountEventRecorded::class, fn (AccountEventRecorded $event) => $event->user->is($user) && $event->event === OAuthAccountEvent::OAuthLinked);
    }

    public function test_a_session_signed_out_meanwhile_cannot_finish_linking(): void
    {
        $user = $this->signedInAndConfirmed();
        $this->startLinking(account: ['id' => 'gh-42', 'email' => 'someone@github.test']);

        $user->forceFill(['password' => Hash::make('changed-elsewhere')])->save();

        $this->get(OAuthPlugin::get()->getOAuthFeature()->getCallbackUrl('github'))->assertRedirect(url('/login'));

        $this->assertGuest();
        $this->assertSame([], app(OAuthIdentities::class)->linkedTo(Guardian::getCurrentOrDefaultFortress(), $user));
    }

    #[WithFortresses('withTermsToAccept')]
    public function test_a_user_the_signed_in_pages_hold_back_cannot_finish_linking(): void
    {
        $user = $this->signedInAndConfirmed();
        $this->startLinking(account: ['id' => 'gh-42', 'email' => 'someone@github.test']);

        $user->forceFill(['name' => 'Needs Terms'])->save();

        $this->get(OAuthPlugin::get()->getOAuthFeature()->getCallbackUrl('github'))->assertRedirect(url('/terms'));

        $this->assertSame([], app(OAuthIdentities::class)->linkedTo(Guardian::getCurrentOrDefaultFortress(), $user));
    }

    public function test_authorizing_the_same_account_again_tells_nobody(): void
    {
        $user = $this->signedInAndConfirmed();
        $this->link($user, 'github', 'gh-42');
        $this->startLinking(account: ['id' => 'gh-42', 'email' => 'someone@github.test']);

        $this->get(OAuthPlugin::get()->getOAuthFeature()->getCallbackUrl('github'))->assertRedirect(url('/account/connections'));

        Event::assertNotDispatched(AccountEventRecorded::class, fn (AccountEventRecorded $event) => $event->event instanceof OAuthAccountEvent);
    }

    public function test_a_callback_nobody_started_signs_a_signed_in_user_nowhere(): void
    {
        $user = $this->signedInAndConfirmed();
        $this->mockSocialiteUser('github', ['id' => 'gh-42']);

        $this->get(OAuthPlugin::get()->getOAuthFeature()->getCallbackUrl('github'))->assertRedirect(url('/'));

        $this->assertSame([], app(OAuthIdentities::class)->linkedTo(Guardian::getCurrentOrDefaultFortress(), $user));
    }

    public function test_a_link_started_for_another_provider_links_nothing(): void
    {
        $user = $this->signedInAndConfirmed();
        $this->startLinking('google', ['id' => 'gh-42']);

        $this->get(OAuthPlugin::get()->getOAuthFeature()->getCallbackUrl('github'))
            ->assertRedirect(url('/account/connections'))
            ->assertSessionHasErrors('oauth');

        $this->assertSame([], app(OAuthIdentities::class)->linkedTo(Guardian::getCurrentOrDefaultFortress(), $user));
    }

    public function test_an_account_of_the_provider_linked_to_someone_else_is_refused(): void
    {
        $this->link($this->createUser(), 'github', 'gh-42');
        $user = $this->signedInAndConfirmed();
        $this->startLinking(account: ['id' => 'gh-42']);

        $this->get(OAuthPlugin::get()->getOAuthFeature()->getCallbackUrl('github'))->assertSessionHasErrors('oauth');

        $this->assertSame([], app(OAuthIdentities::class)->linkedTo(Guardian::getCurrentOrDefaultFortress(), $user));
    }

    public function test_unlinking_removes_the_account_and_records_a_security_event(): void
    {
        $user = $this->signedInAndConfirmed();
        $this->link($user, 'github', 'gh-1');

        $this->assertTrue(app(UnlinkOAuthProvider::class)($user, 'github'));

        $this->assertSame([], app(OAuthIdentities::class)->linkedTo(Guardian::getCurrentOrDefaultFortress(), $user));
        Event::assertDispatched(AccountEventRecorded::class, fn (AccountEventRecorded $event) => $event->user->is($user) && $event->event === OAuthAccountEvent::OAuthUnlinked);
    }

    public function test_unlinking_counts_the_linked_providers_within_the_transaction_that_unlinks(): void
    {
        $user = $this->signedInAndConfirmed();
        $this->link($user, 'github', 'gh-1');
        $this->link($user, 'google', 'go-1');
        $levels = [];
        DB::listen(function ($query) use (&$levels) {
            if (str_contains($query->sql, 'oauth_identities')) {
                $levels[] = $query->connection->transactionLevel();
            }
        });

        app(UnlinkOAuthProvider::class)($user, 'github');

        $this->assertNotEmpty($levels);
        $this->assertNotContains(0, $levels);
    }

    #[WithFortresses('withoutDatabaseTransactions')]
    public function test_unlinking_locks_the_user_within_a_transaction_even_without_database_transactions(): void
    {
        $user = $this->signedInAndConfirmed();
        $this->link($user, 'github', 'gh-1');
        $this->link($user, 'google', 'go-1');
        $levels = [];
        DB::listen(function ($query) use (&$levels) {
            if (str_contains($query->sql, 'oauth_identities')) {
                $levels[] = $query->connection->transactionLevel();
            }
        });

        app(UnlinkOAuthProvider::class)($user, 'github');

        $this->assertNotEmpty($levels);
        $this->assertNotContains(0, $levels);
    }

    public function test_unlinking_asks_for_the_password_first(): void
    {
        $user = $this->createUser();
        $this->actingAs($user);
        $this->link($user, 'github', 'gh-1');

        $this->expectException(PasswordConfirmationException::class);

        app(UnlinkOAuthProvider::class)($user, 'github');
    }

    #[WithFortresses('withoutPasswordReset')]
    public function test_the_only_way_to_sign_in_is_kept_without_a_password_reset(): void
    {
        $user = $this->signedInAndConfirmed();
        $this->link($user, 'github', 'gh-1');

        $this->expectException(OAuthException::class);

        app(UnlinkOAuthProvider::class)($user, 'github');
    }

    #[WithFortresses('withoutPasswordReset')]
    public function test_a_provider_the_fortress_no_longer_offers_does_not_count_as_a_way_to_sign_in(): void
    {
        $user = $this->signedInAndConfirmed();
        $this->link($user, 'github', 'gh-1');
        $this->link($user, 'facebook', 'fb-1');

        $this->expectException(OAuthException::class);

        app(UnlinkOAuthProvider::class)($user, 'github');
    }

    #[WithFortresses('withoutPasswordReset')]
    public function test_a_provider_the_fortress_no_longer_offers_can_be_unlinked(): void
    {
        $user = $this->signedInAndConfirmed();
        $this->link($user, 'github', 'gh-1');
        $this->link($user, 'facebook', 'fb-1');

        $this->assertTrue(app(UnlinkOAuthProvider::class)($user, 'facebook'));
    }

    public function test_the_livewire_page_unlinks_and_comes_back(): void
    {
        $user = $this->signedInAndConfirmed();
        $this->link($user, 'github', 'gh-1');

        Livewire::test(OAuthConnections::class)
            ->call('unlink', 'github')
            ->assertRedirect(url('/account/connections'));

        $this->assertSame([], app(OAuthIdentities::class)->linkedTo(Guardian::getCurrentOrDefaultFortress(), $user));
    }

    public function test_the_livewire_page_sends_to_the_password_confirmation(): void
    {
        $user = $this->createUser();
        $this->actingAs($user);
        $this->link($user, 'github', 'gh-1');

        Livewire::test(OAuthConnections::class)
            ->call('unlink', 'github')
            ->assertRedirect(url('/confirm-password'));
    }

    public function test_a_provider_that_fails_to_answer_links_nothing(): void
    {
        $user = $this->signedInAndConfirmed();
        $driver = \Mockery::mock(Provider::class);
        $driver->shouldReceive('redirect')->andReturn(new RedirectResponse('https://github.test/authorize'));
        $driver->shouldReceive('user')->andThrow(new \RuntimeException('provider rejected the request'));
        Socialite::shouldReceive('driver')->andReturn($driver);

        $this->get(OAuthPlugin::get()->getOAuthConnectionsFeature()->getLinkUrl('github'));
        $this->get(OAuthPlugin::get()->getOAuthFeature()->getCallbackUrl('github'))->assertSessionHasErrors('oauth');

        $this->assertSame([], app(OAuthIdentities::class)->linkedTo(Guardian::getCurrentOrDefaultFortress(), $user));
    }

    public function test_an_account_without_an_id_links_nothing(): void
    {
        $user = $this->signedInAndConfirmed();
        $this->startLinking(account: ['id' => '']);

        $this->get(OAuthPlugin::get()->getOAuthFeature()->getCallbackUrl('github'))->assertSessionHasErrors('oauth');

        $this->assertSame([], app(OAuthIdentities::class)->linkedTo(Guardian::getCurrentOrDefaultFortress(), $user));
    }

    public function test_a_provider_that_fails_to_redirect_sends_back_to_the_page(): void
    {
        $this->signedInAndConfirmed();
        $driver = \Mockery::mock(Provider::class);
        $driver->shouldReceive('redirect')->andThrow(new \RuntimeException('provider is down'));
        Socialite::shouldReceive('driver')->andReturn($driver);

        $this->get(OAuthPlugin::get()->getOAuthConnectionsFeature()->getLinkUrl('github'))
            ->assertRedirect(url('/account/connections'))
            ->assertSessionHasErrors('oauth');
    }

    public function test_unlinking_a_provider_that_is_not_linked_does_nothing(): void
    {
        $user = $this->signedInAndConfirmed();

        $this->assertFalse(app(UnlinkOAuthProvider::class)($user, 'github'));

        Livewire::test(OAuthConnections::class)->call('unlink', 'github')->assertNoRedirect();
        Event::assertNotDispatched(AccountEventRecorded::class, fn (AccountEventRecorded $event) => $event->event instanceof OAuthAccountEvent);
    }

    public function test_the_page_has_its_own_url(): void
    {
        $this->assertSame(url('/account/connections'), OAuthPlugin::get()->oauthConnectionsUrl());
    }
}
