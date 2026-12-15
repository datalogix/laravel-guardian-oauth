<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Events\AccountEventRecorded;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Flow\PostAuthenticationFlowResult;
use Datalogix\GuardianOAuth\Actions\OAuthCallback;
use Datalogix\GuardianOAuth\Enums\OAuthAccountEvent;
use Datalogix\GuardianOAuth\Enums\OAuthEmailCollisionPolicy;
use Datalogix\GuardianOAuth\Exceptions\OAuthException;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Tests\Feature\OAuth\Concerns\MocksSocialite;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;

use function Orchestra\Testbench\Pest\defineEnvironment;

pest()->group('socialite');

uses(MocksSocialite::class);

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [
        Fortress::make()->basic()->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(
            providers: ['github'],
            emailCollisionPolicy: OAuthEmailCollisionPolicy::LinkExisting,
        )),
    ]);
});

function linkOfTheOwnerRefusedWith(array $claims): void
{
    test()->createUser(['email' => 'owner@example.com', 'email_verified_at' => now()]);
    test()->mockSocialiteUser('github', ['id' => 'gh-1', 'email' => 'owner@example.com', ...$claims]);

    try {
        app(OAuthCallback::class)('github');
        test()->fail('The account was linked.');
    } catch (OAuthException) {
        test()->assertGuest();
    }
}

it('links the existing account when the provider e-mail is verified', function () {
    $existing = $this->createUser(['email' => 'existing@example.com', 'email_verified_at' => now()]);

    $user = $this->mockSocialiteUser('github', ['id' => 'gh-6', 'email' => 'existing@example.com']);
    $user->setRaw(['email_verified' => true]);

    $result = app(OAuthCallback::class)('github');

    expect($result)->toEqual(PostAuthenticationFlowResult::authenticated());
    expect(Guardian::user()->is($existing))->toBeTrue();
});

test('an account whose e-mail was never verified is not linked', function () {
    // Whoever registered with the e-mail chose the password, and would keep it after the link.
    $this->createUser(['email' => 'existing@example.com']);
    $this->mockSocialiteUser('github', ['id' => 'gh-6', 'email' => 'existing@example.com', 'email_verified' => true]);

    $this->expectException(OAuthException::class);
    $this->expectExceptionMessage(OAuthException::manualLinkRequired()->getMessage());

    try {
        app(OAuthCallback::class)('github');
    } finally {
        $this->assertGuest();
        $this->assertDatabaseCount('guardian_oauth_identities', 0);
    }
});

test('linking the existing account records a security event for its owner', function () {
    Event::fake([AccountEventRecorded::class]);
    $existing = $this->createUser(['email' => 'existing@example.com', 'email_verified_at' => now()]);
    $this->mockSocialiteUser('github', ['id' => 'gh-6', 'email' => 'existing@example.com', 'email_verified' => true]);

    app(OAuthCallback::class)('github');

    expect(Event::dispatched(AccountEventRecorded::class, fn (AccountEventRecorded $event) => $event->type instanceof OAuthAccountEvent))->toHaveCount(1);
    Event::assertDispatched(AccountEventRecorded::class, fn (AccountEventRecorded $event) => $event->user->is($existing)
        && $event->type === OAuthAccountEvent::OAuthLinked
        && $event->details['provider'] === 'GitHub');
});

test('logging in with an account already linked records no security event', function () {
    $this->createUser(['email' => 'existing@example.com', 'email_verified_at' => now()]);
    $this->mockSocialiteUser('github', ['id' => 'gh-6', 'email' => 'existing@example.com', 'email_verified' => true]);
    app(OAuthCallback::class)('github');

    $this->app['auth']->guard()->logout();
    Event::fake([AccountEventRecorded::class]);

    app(OAuthCallback::class)('github');

    Event::assertNotDispatched(AccountEventRecorded::class, fn (AccountEventRecorded $event) => $event->type instanceof OAuthAccountEvent);
});

test('the existing account is linked when the provider vouches for the e-mail', function (array $claims) {
    $existing = $this->createUser(['email' => 'owner@example.com', 'email_verified_at' => now()]);

    $this->mockSocialiteUser('github', ['id' => 'gh-1', 'email' => 'owner@example.com', ...$claims]);

    app(OAuthCallback::class)('github');

    expect(Guardian::user()->is($existing))->toBeTrue();
})->with([
    'email_verified' => [['email_verified' => true]],
    'verified_email' => [['verified_email' => true]],
    'a boolean sent as text' => [['email_verified' => 'true']],
]);

test('the existing account is not linked otherwise', function (array $claims) {
    linkOfTheOwnerRefusedWith($claims);
})->with([
    'an unverified claim' => [['email_verified' => false]],
    'a boolean sent as text' => [['verified_email' => 'false']],
    'a verified account is not a verified e-mail' => [['verified' => true]],
    'no claim at all' => [[]],
]);

test('a refusal because of an ignored verified claim tells what to configure', function () {
    // The log says why the user was refused.
    Log::spy();

    linkOfTheOwnerRefusedWith(['verified' => true]);

    Log::shouldHaveReceived('warning')->once()->withArgs(
        fn (string $message) => str_contains($message, '[github]')
            && str_contains($message, '[verified]')
            && str_contains($message, 'emailVerifiedUsing')
            && ! str_contains($message, 'owner@example.com')
    );
});

test('a refusal without such a claim does not warn', function () {
    Log::spy();

    linkOfTheOwnerRefusedWith([]);

    Log::shouldNotHaveReceived('warning');
});

test('a refusal because the provider says unverified does not warn', function () {
    Log::spy();

    linkOfTheOwnerRefusedWith(['email_verified' => false]);

    Log::shouldNotHaveReceived('warning');
});

test('a provider user without raw claims is not trusted and not warned about', function () {
    Log::spy();
    $this->createUser(['email' => 'owner@example.com', 'email_verified_at' => now()]);

    $this->mockContractOnlySocialiteUser('github', 'gh-1', 'owner@example.com');

    try {
        app(OAuthCallback::class)('github');
        $this->fail('The account was linked.');
    } catch (OAuthException) {
        $this->assertGuest();
        Log::shouldNotHaveReceived('warning');
    }
});
