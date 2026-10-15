<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\AuthenticationFlowResult;
use Datalogix\GuardianOAuth\Actions\OAuthCallback;
use Datalogix\GuardianOAuth\Enums\OAuthEmailCollisionPolicy;
use Datalogix\GuardianOAuth\Exceptions\OAuthException;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Tests\Feature\OAuth\Concerns\MocksSocialite;
use Datalogix\GuardianOAuth\Tests\TestCase;
use Datalogix\GuardianPluginKit\Testing\Fixtures\UserWithoutEmailVerification;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\Group;

/**
 * Laravel's default user model keeps `email_verified_at` without implementing `MustVerifyEmail`.
 */
#[Group('socialite')]
class OAuthCallbackLinkWithoutMustVerifyEmailTest extends TestCase
{
    use MocksSocialite;

    protected function getEnvironmentSetUp($app): void
    {
        parent::getEnvironmentSetUp($app);

        $app['config']->set('auth.providers.users.model', UserWithoutEmailVerification::class);
    }

    protected function fortresses(): array
    {
        return [Fortress::make()->basic()->plugin(OAuthPlugin::make(providers: ['github'], emailCollisionPolicy: OAuthEmailCollisionPolicy::LinkExisting))];
    }

    protected function createPlainUser(array $attributes): UserWithoutEmailVerification
    {
        return UserWithoutEmailVerification::create(['name' => 'Jane', 'password' => Hash::make('password'), ...$attributes]);
    }

    public function test_an_account_with_a_verified_column_is_linked(): void
    {
        $existing = $this->createPlainUser(['email' => 'jane@example.com', 'email_verified_at' => now()]);
        $this->mockSocialiteUser('github', ['id' => 'gh-1', 'email' => 'jane@example.com', 'email_verified' => true]);

        $this->assertEquals(AuthenticationFlowResult::authenticated(), app(OAuthCallback::class)('github'));
        $this->assertTrue(Guardian::user()->is($existing));
    }

    public function test_an_account_never_verified_is_not(): void
    {
        $this->createPlainUser(['email' => 'jane@example.com']);
        $this->mockSocialiteUser('github', ['id' => 'gh-1', 'email' => 'jane@example.com', 'email_verified' => true]);

        $this->expectException(OAuthException::class);
        $this->expectExceptionMessage(OAuthException::manualLinkRequired()->getMessage());

        app(OAuthCallback::class)('github');
    }
}
