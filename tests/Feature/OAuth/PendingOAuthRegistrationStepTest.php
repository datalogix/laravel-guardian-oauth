<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\PendingOAuthRegistrationStep;
use Datalogix\GuardianOAuth\Tests\TestCase;

class PendingOAuthRegistrationStepTest extends TestCase
{
    protected function fortresses(): array
    {
        return [Fortress::make()->basic()->plugin(OAuthPlugin::make(providers: ['github']))];
    }

    public function test_has_pending_state_reflects_a_pending_oauth_registration(): void
    {
        $step = new PendingOAuthRegistrationStep;

        $this->assertFalse($step->hasPendingState());

        OAuthPlugin::get()->startPendingOAuthRegistration(
            provider: 'github',
            providerUserId: 'gh-1',
            email: 'pending@example.com',
            name: 'Pending User',
            avatar: null,
        );

        $this->assertTrue($step->hasPendingState());
    }

    public function test_resolve_user_is_always_null(): void
    {
        $this->assertNull((new PendingOAuthRegistrationStep)->resolveUser());
    }

    public function test_is_valid_is_always_true(): void
    {
        $this->assertTrue((new PendingOAuthRegistrationStep)->isValid());
    }

    public function test_authorize_is_a_no_op(): void
    {
        $this->expectNotToPerformAssertions();

        (new PendingOAuthRegistrationStep)->authorize(null);
    }

    public function test_clear_removes_the_pending_registration_session(): void
    {
        OAuthPlugin::get()->startPendingOAuthRegistration(
            provider: 'github',
            providerUserId: 'gh-2',
            email: 'pending2@example.com',
            name: 'Pending User Two',
            avatar: null,
        );

        $step = new PendingOAuthRegistrationStep;
        $this->assertTrue($step->hasPendingState());

        $step->clear();

        $this->assertFalse($step->hasPendingState());
        $this->assertFalse(OAuthPlugin::get()->hasPendingOAuthRegistration());
    }
}
