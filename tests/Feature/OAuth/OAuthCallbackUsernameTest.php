<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Enums\IdentifierKey;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Support\AuthenticationFlowResult;
use Datalogix\GuardianOAuth\Actions\OAuthCallback;
use Datalogix\GuardianOAuth\Exceptions\OAuthException;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Tests\Feature\OAuth\Concerns\MocksSocialite;
use Datalogix\GuardianOAuth\Tests\TestCase;
use Datalogix\GuardianPluginKit\Testing\Attributes\WithFortresses;
use Datalogix\GuardianPluginKit\Testing\Fixtures\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

#[Group('socialite')]
class OAuthCallbackUsernameTest extends TestCase
{
    use MocksSocialite;

    protected function fortresses(): array
    {
        return [Fortress::make()->basic()->identifierKey(IdentifierKey::Username)->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github'], createUserIfMissing: true, storeTokens: true))];
    }

    /**
     * Without a transaction, a row inserted during the sign-up stays, like another request's.
     */
    protected function withoutTransactions(): array
    {
        return [Fortress::make()->basic()->identifierKey(IdentifierKey::Username)->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github'], createUserIfMissing: true))->databaseTransactions(false)];
    }

    protected function tearDown(): void
    {
        Str::createRandomStringsNormally();

        parent::tearDown();
    }

    public function test_it_generates_a_username_for_a_new_user_and_stores_oauth_tokens(): void
    {
        $this->mockSocialiteUser('github', [
            'id' => 'gh-1',
            'email' => 'newbie@example.com',
            'email_verified' => true,
            'nickname' => 'Cool_Nickname!',
            'token' => 'access-token-value',
            'refreshToken' => 'refresh-token-value',
            'expiresIn' => 3600,
        ]);

        $result = app(OAuthCallback::class)('github');

        $this->assertEquals(AuthenticationFlowResult::authenticated(), $result);

        $user = User::whereEmail('newbie@example.com')->firstOrFail();
        $this->assertNotEmpty($user->username);
        // What signing in with it accepts.
        $this->assertTrue(Validator::make(['login' => $user->username], ['login' => IdentifierKey::Username->rules()])->passes());

        $identity = DB::table('oauth_identities')->where('provider_user_id', 'gh-1')->first();
        $this->assertNotNull($identity->access_token);
        $this->assertNotNull($identity->refresh_token);
        $this->assertNotNull($identity->token_expires_at);
    }

    public static function usernameSources(): array
    {
        return [
            'the nickname' => [['nickname' => 'The.Nick', 'name' => 'Full Name', 'email' => 'mail@example.com'], 'thenick'],
            'the name without a nickname' => [['nickname' => null, 'name' => 'Full Name', 'email' => 'mail@example.com'], 'fullname'],
            'the e-mail without a nickname or name' => [['nickname' => null, 'name' => null, 'email' => 'mail.box@example.com'], 'mailbox'],
            'the provider when nothing is usable' => [['nickname' => '***', 'name' => null, 'email' => 'x@example.com'], 'github'],
        ];
    }

    #[DataProvider('usernameSources')]
    public function test_the_username_is_derived_from_the_best_available_source(array $attributes, string $prefix): void
    {
        $this->mockSocialiteUser('github', ['id' => 'gh-source', ...$attributes, 'email_verified' => true]);

        app(OAuthCallback::class)('github');

        $this->assertStringStartsWith($prefix, User::whereEmail($attributes['email'])->firstOrFail()->username);
    }

    #[WithFortresses('withoutTransactions')]
    public function test_a_username_taken_in_the_meantime_fails_the_sign_in_without_blaming_the_email(): void
    {
        // Another request takes the generated username between the lookup and the insert.
        User::creating(fn (User $user) => DB::table('users')->insert([
            'name' => 'Racer',
            'email' => 'someone-else@example.com',
            'username' => $user->username,
            'password' => 'x',
        ]));

        $this->mockSocialiteUser('github', ['id' => 'gh-race', 'email' => 'race@example.com', 'nickname' => 'racer', 'email_verified' => true]);

        try {
            app(OAuthCallback::class)('github');
            $this->fail('The duplicate username was accepted.');
        } catch (OAuthException $exception) {
            $this->assertSame(OAuthException::unableToAuthenticate()->getMessage(), $exception->getMessage());
            $this->assertGuest();
        }
    }

    public function test_it_retries_with_a_random_suffix_when_the_deterministic_username_is_taken(): void
    {
        // Takes the deterministic username, forcing the random retries.
        $this->createUser(['username' => 'testuser20aed8']);

        $this->mockSocialiteUser('github', ['id' => 'gh-retry-1', 'email' => 'retry@example.com', 'nickname' => 'testuser', 'email_verified' => true]);

        $result = app(OAuthCallback::class)('github');

        $this->assertEquals(AuthenticationFlowResult::authenticated(), $result);

        $user = User::whereEmail('retry@example.com')->firstOrFail();
        $this->assertNotSame('testuser20aed8', $user->username);
        $this->assertStringStartsWith('testuser', $user->username);
    }

    public function test_it_falls_back_to_a_fully_random_username_once_every_retry_collides(): void
    {
        // Every retry collides too, forcing the fully random fallback.
        $deterministic = 'testuser'.Str::lower(substr(sha1('gh-exhaust-1'), 0, 6));
        $this->createUser(['username' => $deterministic]);

        Str::createRandomStringsUsing(fn () => 'zzzzzz');
        $this->createUser(['username' => 'testuserzzzzzz']);

        $this->mockSocialiteUser('github', ['id' => 'gh-exhaust-1', 'email' => 'exhaust@example.com', 'nickname' => 'testuser', 'email_verified' => true]);

        $result = app(OAuthCallback::class)('github');

        $this->assertEquals(AuthenticationFlowResult::authenticated(), $result);

        $user = User::whereEmail('exhaust@example.com')->firstOrFail();
        $this->assertStringStartsWith('user', $user->username);
        $this->assertStringStartsNotWith('testuser', $user->username);
    }
}
