<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Actions\Login;
use Datalogix\Guardian\Events\AccountEventRecorded;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Flow\PostAuthenticationFlow;
use Datalogix\Guardian\Support\Flow\PostAuthenticationFlowResult;
use Datalogix\Guardian\Testing\Fixtures\Steps\AcceptTermsStep;
use Datalogix\GuardianOAuth\Actions\OAuthCallback;
use Datalogix\GuardianOAuth\Enums\OAuthAccountEvent;
use Datalogix\GuardianOAuth\Enums\OAuthEmailCollisionPolicy;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthIdentities;
use Datalogix\GuardianOAuth\Tests\Feature\OAuth\Concerns\MocksSocialite;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;

use function Orchestra\Testbench\Pest\defineEnvironment;

// An existing account logging in with a provider, which an authentication step stops, like a second factor.

uses(MocksSocialite::class);

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [
        Fortress::make()->basic()->emailVerification(isRequired: false)
            ->plugin(OAuthPlugin::make(providers: ['github'], emailCollisionPolicy: OAuthEmailCollisionPolicy::LinkExisting))
            ->authenticationStep('terms', AcceptTermsStep::class),
    ]);
});

function createUserWhoMustAcceptTheTerms(): Model
{
    return test()->createUser([
        'name' => 'Needs Terms',
        'email' => 'existing@example.com',
        'email_verified_at' => now(),
        'password' => Hash::make('secret123'),
    ]);
}

function identitiesLinkedPastTheTermsStep(Model $user): array
{
    return app(OAuthIdentities::class)->linkedTo(Guardian::getCurrentOrDefaultFortress(), $user);
}

function passTheTermsStep(Model $user): void
{
    app(PostAuthenticationFlow::class)->complete('terms', $user);
}

it('links the existing account only once the step is passed', function () {
    $user = createUserWhoMustAcceptTheTerms();
    Event::fake([AccountEventRecorded::class]);
    $this->mockSocialiteUser('github', ['id' => 'gh-6', 'email' => 'existing@example.com', 'email_verified' => true]);

    expect(app(OAuthCallback::class)('github'))->toEqual(PostAuthenticationFlowResult::pending('terms'));

    expect(identitiesLinkedPastTheTermsStep($user))->toBe([]);
    Event::assertNotDispatched(AccountEventRecorded::class, fn (AccountEventRecorded $event) => $event->type === OAuthAccountEvent::OAuthLinked);

    passTheTermsStep($user);

    expect(identitiesLinkedPastTheTermsStep($user))->not->toBe([]);
    Event::assertDispatched(AccountEventRecorded::class, fn (AccountEventRecorded $event) => $event->user->is($user) && $event->type === OAuthAccountEvent::OAuthLinked);
});

test('an abandoned step does not link on the next login', function () {
    $user = createUserWhoMustAcceptTheTerms();
    $this->mockSocialiteUser('github', ['id' => 'gh-6', 'email' => 'existing@example.com', 'email_verified' => true]);
    app(OAuthCallback::class)('github');

    app(Login::class)(['identifier' => $user->email, 'password' => 'secret123']);
    passTheTermsStep($user);

    expect(Guardian::user()->is($user))->toBeTrue();
    expect(identitiesLinkedPastTheTermsStep($user))->toBe([]);
});
