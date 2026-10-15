<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Actions\Login;
use Datalogix\Guardian\Events\AccountEventRecorded;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\AuthenticationFlowResult;
use Datalogix\Guardian\Support\PostAuthenticationFlow;
use Datalogix\GuardianOAuth\Actions\OAuthCallback;
use Datalogix\GuardianOAuth\Enums\OAuthAccountEvent;
use Datalogix\GuardianOAuth\Enums\OAuthEmailCollisionPolicy;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthIdentities;
use Datalogix\GuardianOAuth\Tests\Feature\OAuth\Concerns\MocksSocialite;
use Datalogix\GuardianOAuth\Tests\TestCase;
use Datalogix\GuardianPluginKit\Testing\Fixtures\Steps\AcceptTermsStep;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;

/**
 * An existing account signing in with a provider, which an authentication step stops, like a second factor.
 */
class OAuthCallbackAuthenticationStepTest extends TestCase
{
    use MocksSocialite;

    protected function fortresses(): array
    {
        return [
            Fortress::make()->basic()->emailVerification(isRequired: false)
                ->plugin(OAuthPlugin::make(providers: ['github'], emailCollisionPolicy: OAuthEmailCollisionPolicy::LinkExisting))
                ->authenticationStep('terms', AcceptTermsStep::class),
        ];
    }

    protected function createUserWhoMustAcceptTheTerms(): Model
    {
        return $this->createUser([
            'name' => 'Needs Terms',
            'email' => 'existing@example.com',
            'email_verified_at' => now(),
            'password' => Hash::make('secret123'),
        ]);
    }

    protected function linkedTo(Model $user): array
    {
        return app(OAuthIdentities::class)->linkedTo(Guardian::getCurrentOrDefaultFortress(), $user);
    }

    protected function passTheStep(Model $user): void
    {
        app(PostAuthenticationFlow::class)->finalize($user);
    }

    public function test_the_existing_account_is_linked_only_once_the_step_is_passed(): void
    {
        $user = $this->createUserWhoMustAcceptTheTerms();
        Event::fake([AccountEventRecorded::class]);
        $this->mockSocialiteUser('github', ['id' => 'gh-6', 'email' => 'existing@example.com', 'email_verified' => true]);

        $this->assertEquals(AuthenticationFlowResult::pending('terms'), app(OAuthCallback::class)('github'));

        $this->assertSame([], $this->linkedTo($user));
        Event::assertNotDispatched(AccountEventRecorded::class, fn (AccountEventRecorded $event) => $event->event === OAuthAccountEvent::OAuthLinked);

        $this->passTheStep($user);

        $this->assertNotSame([], $this->linkedTo($user));
        Event::assertDispatched(AccountEventRecorded::class, fn (AccountEventRecorded $event) => $event->user->is($user) && $event->event === OAuthAccountEvent::OAuthLinked);
    }

    public function test_an_abandoned_step_does_not_link_on_the_next_sign_in(): void
    {
        $user = $this->createUserWhoMustAcceptTheTerms();
        $this->mockSocialiteUser('github', ['id' => 'gh-6', 'email' => 'existing@example.com', 'email_verified' => true]);
        app(OAuthCallback::class)('github');

        app(Login::class)(['login' => $user->email, 'password' => 'secret123']);
        $this->passTheStep($user);

        $this->assertTrue(Guardian::user()->is($user));
        $this->assertSame([], $this->linkedTo($user));
    }
}
