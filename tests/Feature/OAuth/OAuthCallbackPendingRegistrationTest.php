<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Support\AuthenticationFlowResult;
use Datalogix\GuardianOAuth\Actions\OAuthCallback;
use Datalogix\GuardianOAuth\Exceptions\OAuthException;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Tests\Feature\OAuth\Concerns\MocksSocialite;
use Datalogix\GuardianOAuth\Tests\TestCase;
use Datalogix\GuardianPluginKit\Testing\Attributes\WithFortresses;
use Datalogix\GuardianPluginKit\Testing\Fixtures\Enums\CpfIdentifier;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use PHPUnit\Framework\Attributes\Group;

/**
 * A CPF cannot come from the provider, so the user finishes the registration first.
 */
#[Group('socialite')]
class OAuthCallbackPendingRegistrationTest extends TestCase
{
    use MocksSocialite;

    protected function fortresses(): array
    {
        return [Fortress::make()->basic()->identifierKey(CpfIdentifier::Cpf)->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github'], createUserIfMissing: true))];
    }

    protected function storingTokens(): array
    {
        return [Fortress::make()->basic()->identifierKey(CpfIdentifier::Cpf)->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github'], createUserIfMissing: true, storeTokens: true))];
    }

    public function test_a_cpf_identifier_defers_to_a_pending_registration_instead_of_creating_a_user_directly(): void
    {
        $this->mockSocialiteUser('github', ['id' => 'gh-8', 'email' => 'pending@example.com', 'email_verified' => true]);

        $result = app(OAuthCallback::class)('github');

        $this->assertEquals(AuthenticationFlowResult::pending('oauth-registration'), $result);
        $this->assertTrue(OAuthPlugin::get()->hasPendingOAuthRegistration());
        $this->assertDatabaseMissing('users', ['email' => 'pending@example.com']);
        $this->assertNull(OAuthPlugin::get()->getPendingOAuthRegistrationSession()['access_token']);
    }

    public function test_a_registration_left_by_an_earlier_attempt_is_not_completed_by_a_later_callback(): void
    {
        $driver = \Mockery::mock(Provider::class);
        $driver->shouldReceive('user')->andReturn(
            $this->fakeSocialiteUser(['id' => 'gh-8', 'email' => 'pending@example.com', 'email_verified' => true]),
            // Without an e-mail, this account is neither found nor registered.
            $this->fakeSocialiteUser(['id' => 'gh-9', 'email' => null]),
        );
        Socialite::shouldReceive('driver')->with('github')->andReturn($driver);

        $this->assertEquals(AuthenticationFlowResult::pending('oauth-registration'), app(OAuthCallback::class)('github'));

        try {
            app(OAuthCallback::class)('github');
            $this->fail('The callback should have found no account.');
        } catch (OAuthException) {
            $this->assertFalse(OAuthPlugin::get()->hasPendingOAuthRegistration());
        }
    }

    #[WithFortresses('storingTokens')]
    public function test_pending_registration_captures_the_oauth_tokens_for_later_linking(): void
    {
        $this->mockSocialiteUser('github', [
            'id' => 'gh-1',
            'email' => 'pending@example.com',
            'email_verified' => true,
            'token' => 'access-token-value',
            'refreshToken' => 'refresh-token-value',
            'expiresIn' => 3600,
        ]);

        $result = app(OAuthCallback::class)('github');

        $this->assertEquals(AuthenticationFlowResult::pending('oauth-registration'), $result);

        $session = OAuthPlugin::get()->getPendingOAuthRegistrationSession();
        $this->assertSame('access-token-value', $session['access_token']);
        $this->assertSame('refresh-token-value', $session['refresh_token']);
        $this->assertNotNull($session['token_expires_at']);
    }
}
