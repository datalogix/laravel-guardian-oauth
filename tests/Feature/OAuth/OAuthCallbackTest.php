<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Enums\AccountEvent;
use Datalogix\Guardian\Events\AccountEventRecorded;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\AuthenticationFlowResult;
use Datalogix\GuardianOAuth\Actions\OAuthCallback;
use Datalogix\GuardianOAuth\Enums\OAuthEmailCollisionPolicy;
use Datalogix\GuardianOAuth\Exceptions\OAuthException;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthIdentities;
use Datalogix\GuardianOAuth\Tests\Feature\OAuth\Concerns\MocksSocialite;
use Datalogix\GuardianOAuth\Tests\TestCase;
use Datalogix\GuardianPluginKit\Testing\Attributes\WithFortresses;
use Datalogix\GuardianPluginKit\Testing\Fixtures\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\GenericUser;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Mockery;
use PDOException;
use PHPUnit\Framework\Attributes\Group;
use ReflectionMethod;

#[Group('socialite')]
class OAuthCallbackTest extends TestCase
{
    use MocksSocialite;

    protected function fortresses(): array
    {
        return [Fortress::make()->basic()->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github'], createUserIfMissing: true))];
    }

    /**
     * Without a transaction, a row inserted during the sign-up stays, like another request's.
     */
    protected function withoutTransactions(): array
    {
        return [Fortress::make()->basic()->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github'], createUserIfMissing: true))->databaseTransactions(false)];
    }

    protected function linkingVerifiedEmails(): array
    {
        return [Fortress::make()->basic()->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github'], createUserIfMissing: true, emailCollisionPolicy: OAuthEmailCollisionPolicy::LinkExisting))];
    }

    protected function withoutAutoCreate(): array
    {
        return [Fortress::make()->basic()->plugin(OAuthPlugin::make(providers: ['github'], createUserIfMissing: false))];
    }

    protected function withoutSignUp(): array
    {
        return [Fortress::make()->basic()->plugin(OAuthPlugin::make(providers: ['github']))];
    }

    protected function withSignUp(): array
    {
        return [Fortress::make()->product()->default()->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github']))];
    }

    public function test_it_creates_a_new_user_and_logs_them_in(): void
    {
        Event::fake([Registered::class]);

        $this->mockSocialiteUser('github', ['id' => 'gh-1', 'email' => 'new-oauth@example.com', 'name' => 'OAuth User', 'email_verified' => true]);

        $result = app(OAuthCallback::class)('github');

        $this->assertEquals(AuthenticationFlowResult::authenticated(), $result);
        $this->assertDatabaseHas('users', ['email' => 'new-oauth@example.com']);
        $this->assertTrue(Guardian::isAuthenticated());
        Event::assertDispatched(Registered::class);
    }

    public function test_an_account_made_by_the_provider_is_kept_as_a_sign_up(): void
    {
        Event::fake([AccountEventRecorded::class]);
        $this->mockSocialiteUser('github', ['id' => 'gh-1', 'email' => 'new-oauth@example.com', 'email_verified' => true]);

        app(OAuthCallback::class)('github');

        $user = User::whereEmail('new-oauth@example.com')->firstOrFail();
        Event::assertDispatched(AccountEventRecorded::class, function (AccountEventRecorded $event) use ($user) {
            return $event->user->is($user) && $event->event === AccountEvent::LoginSucceeded && $event->details['method'] === 'oauth_sign_up'
                && $event->event->describe($event->details) === 'Signed up with GitHub';
        });
    }

    public function test_signing_in_with_a_provider_does_not_remember_the_browser(): void
    {
        $this->mockSocialiteUser('github', ['id' => 'gh-1', 'email' => 'new-oauth@example.com', 'email_verified' => true]);

        app(OAuthCallback::class)('github');

        $this->assertNull(app('cookie')->queued(Guardian::auth()->getRecallerName()));
    }

    public function test_it_logs_in_a_previously_linked_user(): void
    {
        $this->mockSocialiteUser('github', ['id' => 'gh-2', 'email' => 'linked@example.com', 'email_verified' => true]);
        app(OAuthCallback::class)('github');

        $user = User::whereEmail('linked@example.com')->firstOrFail();
        $this->assertTrue(Guardian::user()->is($user));
        $this->assertDatabaseHas('oauth_identities', ['provider_user_id' => 'gh-2']);

        Guardian::auth()->logout();

        $this->mockSocialiteUser('github', ['id' => 'gh-2', 'email' => 'linked@example.com', 'email_verified' => true]);
        app(OAuthCallback::class)('github');

        $this->assertTrue(Guardian::user()->is($user));
        $this->assertDatabaseCount('oauth_identities', 1);
    }

    public function test_a_verified_provider_email_marks_the_new_user_as_verified(): void
    {
        $oauthUser = $this->mockSocialiteUser('github', ['id' => 'gh-verified', 'email' => 'verified@example.com']);
        $oauthUser->setRaw(['email_verified' => true]);

        app(OAuthCallback::class)('github');

        $user = User::whereEmail('verified@example.com')->firstOrFail();
        $this->assertNotNull($user->email_verified_at);
    }

    public function test_a_provider_user_without_raw_claims_is_not_given_an_account(): void
    {
        // Nothing says the e-mail is verified, so it could be the e-mail of someone else.
        $this->mockContractOnlySocialiteUser('github', 'gh-raw', 'no-claims@example.com');

        try {
            app(OAuthCallback::class)('github');
            $this->fail('An account was created for an e-mail the provider did not verify.');
        } catch (OAuthException $exception) {
            $this->assertSame(OAuthException::emailNotVerified()->errors(), $exception->errors());
        }

        $this->assertDatabaseMissing('users', ['email' => 'no-claims@example.com']);
    }

    public function test_an_unverified_provider_email_is_not_given_an_account(): void
    {
        $this->mockSocialiteUser('github', ['id' => 'gh-unverified', 'email' => 'someone-else@example.com', 'email_verified' => false]);

        $this->expectException(OAuthException::class);

        try {
            app(OAuthCallback::class)('github');
        } finally {
            $this->assertDatabaseMissing('users', ['email' => 'someone-else@example.com']);
        }
    }

    #[WithFortresses('linkingVerifiedEmails')]
    public function test_it_rejects_a_user_who_cannot_access_the_fortress(): void
    {
        // The account is found and would be linked: only the access of the user stops it.
        $this->createUser(['email' => 'blocked@example.com', 'email_verified_at' => now(), 'can_access' => false]);

        $this->mockSocialiteUser('github', ['id' => 'gh-3', 'email' => 'blocked@example.com', 'email_verified' => true]);

        $this->expectException(OAuthException::class);
        $this->expectExceptionMessage(OAuthException::cannotAccess()->getMessage());

        try {
            app(OAuthCallback::class)('github');
        } finally {
            $this->assertGuest();
            $this->assertDatabaseCount('oauth_identities', 0);
        }
    }

    public function test_a_blocked_user_with_an_already_linked_identity_is_rejected(): void
    {
        $user = $this->createUser(['can_access' => false]);
        app(OAuthIdentities::class)->link(Guardian::getCurrentOrDefaultFortress(), $user, 'github', 'gh-1');

        $this->mockSocialiteUser('github', ['id' => 'gh-1', 'email' => $user->email]);

        $this->expectException(OAuthException::class);
        $this->expectExceptionMessage(OAuthException::cannotAccess()->getMessage());

        app(OAuthCallback::class)('github');
    }

    public function test_it_throws_for_a_disabled_provider(): void
    {
        $this->mockSocialiteUser('github', ['id' => 'gh-4']);

        $this->expectException(OAuthException::class);
        $this->expectExceptionMessage(OAuthException::providerNotEnabled()->getMessage());

        app(OAuthCallback::class)('gitlab');
    }

    public function test_a_blank_provider_user_id_is_rejected(): void
    {
        $this->mockSocialiteUser('github', ['id' => '']);

        $this->expectException(OAuthException::class);
        $this->expectExceptionMessage(OAuthException::unableToAuthenticate()->getMessage());

        app(OAuthCallback::class)('github');
    }

    public function test_it_cannot_create_a_user_without_an_email_from_the_provider(): void
    {
        $this->mockSocialiteUser('github', ['id' => 'gh-1', 'email' => '']);

        $this->expectException(OAuthException::class);
        $this->expectExceptionMessage(OAuthException::noAccountFound()->getMessage());

        app(OAuthCallback::class)('github');
    }

    #[WithFortresses('withoutAutoCreate')]
    public function test_it_throws_no_account_found_instead_of_auto_creating_a_user(): void
    {
        $this->mockSocialiteUser('github', ['id' => 'gh-1', 'email' => 'unknown@example.com']);

        try {
            app(OAuthCallback::class)('github');
            $this->fail('A user was created.');
        } catch (OAuthException $exception) {
            $this->assertSame(OAuthException::noAccountFound()->getMessage(), $exception->getMessage());
            $this->assertDatabaseMissing('users', ['email' => 'unknown@example.com']);
        }
    }

    #[WithFortresses('withoutSignUp')]
    public function test_a_fortress_without_sign_up_creates_no_users_by_default(): void
    {
        $this->mockSocialiteUser('github', ['id' => 'gh-1', 'email' => 'stranger@example.com', 'email_verified' => true]);

        try {
            app(OAuthCallback::class)('github');
            $this->fail('A user was created.');
        } catch (OAuthException $exception) {
            $this->assertSame(OAuthException::noAccountFound()->getMessage(), $exception->getMessage());
            $this->assertDatabaseMissing('users', ['email' => 'stranger@example.com']);
        }
    }

    #[WithFortresses('withSignUp')]
    public function test_a_fortress_with_sign_up_creates_users_by_default(): void
    {
        $this->mockSocialiteUser('github', ['id' => 'gh-1', 'email' => 'newcomer@example.com', 'name' => 'Newcomer', 'email_verified' => true]);

        app(OAuthCallback::class)('github');

        $this->assertDatabaseHas('users', ['email' => 'newcomer@example.com']);
    }

    #[WithFortresses('withoutTransactions')]
    public function test_an_account_created_with_the_same_email_in_the_meantime_is_reported_as_existing(): void
    {
        // Another request creates the account between the lookup and the insert.
        User::creating(fn (User $user) => DB::table('users')->insert([
            'name' => 'Racer',
            'email' => $user->email,
            'password' => 'x',
        ]));

        $this->mockSocialiteUser('github', ['id' => 'gh-race', 'email' => 'race@example.com', 'email_verified' => true]);

        try {
            app(OAuthCallback::class)('github');
            $this->fail('The duplicate account was created.');
        } catch (OAuthException $exception) {
            $this->assertSame(OAuthException::emailAlreadyExists()->getMessage(), $exception->getMessage());
            $this->assertGuest();
        }
    }

    public function test_store_identity_is_a_no_op_for_a_non_model_authenticatable(): void
    {
        $method = new ReflectionMethod(OAuthCallback::class, 'storeIdentity');
        $method->setAccessible(true);

        $oauthUser = $this->fakeSocialiteUser(['id' => 'nm-1', 'email' => 'nm@example.com']);

        $method->invoke(app(OAuthCallback::class), 'github', 'nm-1', $oauthUser, new GenericUser(['id' => 1]));

        $this->assertDatabaseCount('oauth_identities', 0);
    }

    public function test_store_identity_translates_a_query_exception_into_identity_already_linked(): void
    {
        // A concurrent insert that the checks of link() cannot catch.
        $identities = Mockery::mock(OAuthIdentities::class);
        $identities->shouldReceive('link')->once()->andThrow(
            new QueryException('sqlite', 'insert into "oauth_identities" ...', [], new PDOException('UNIQUE constraint failed'))
        );
        $identities->shouldReceive('findAuthenticatableId')->andReturnNull();
        $this->app->instance(OAuthIdentities::class, $identities);

        $this->mockSocialiteUser('github', ['id' => 'qe-1', 'email' => 'qe@example.com', 'email_verified' => true]);

        try {
            app(OAuthCallback::class)('github');
            $this->fail('The concurrent link was not reported.');
        } catch (OAuthException $exception) {
            $this->assertSame(OAuthException::identityAlreadyLinked()->getMessage(), $exception->getMessage());
            $this->assertGuest();
        }
    }

    public function test_a_new_user_whose_identity_fails_to_link_is_not_created(): void
    {
        Event::fake([Registered::class]);
        $identities = Mockery::mock(OAuthIdentities::class);
        $identities->shouldReceive('link')->once()->andThrow(
            new QueryException('sqlite', 'insert into "oauth_identities" ...', [], new PDOException('UNIQUE constraint failed'))
        );
        $identities->shouldReceive('findAuthenticatableId')->andReturnNull();
        $this->app->instance(OAuthIdentities::class, $identities);

        $this->mockSocialiteUser('github', ['id' => 'qe-2', 'email' => 'new-qe@example.com', 'email_verified' => true]);

        try {
            app(OAuthCallback::class)('github');
            $this->fail('The concurrent link was not reported.');
        } catch (OAuthException) {
            // expected
        }

        $this->assertDatabaseMissing('users', ['email' => 'new-qe@example.com']);
        Event::assertNotDispatched(Registered::class);
    }
}
