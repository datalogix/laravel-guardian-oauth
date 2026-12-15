<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Enums\AccountEvent;
use Datalogix\Guardian\Events\AccountEventRecorded;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Flow\PostAuthenticationFlowResult;
use Datalogix\Guardian\Testing\Fixtures\User;
use Datalogix\GuardianOAuth\Actions\OAuthCallback;
use Datalogix\GuardianOAuth\Exceptions\OAuthException;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthIdentities;
use Datalogix\GuardianOAuth\Tests\Feature\OAuth\Concerns\MocksSocialite;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\GenericUser;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Event;
use Mockery;
use PDOException;
use ReflectionMethod;

use function Orchestra\Testbench\Pest\defineEnvironment;

pest()->group('socialite');

uses(MocksSocialite::class);

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github'], createUserIfMissing: true))]);
});

it('creates a new user and logs them in', function () {
    Event::fake([Registered::class]);

    $this->mockSocialiteUser('github', ['id' => 'gh-1', 'email' => 'new-oauth@example.com', 'name' => 'OAuth User', 'email_verified' => true]);

    $result = app(OAuthCallback::class)('github');

    expect($result)->toEqual(PostAuthenticationFlowResult::authenticated());
    $this->assertDatabaseHas('users', ['email' => 'new-oauth@example.com']);
    expect(Guardian::isAuthenticated())->toBeTrue();
    Event::assertDispatched(Registered::class);
});

test('an account made by the provider is kept as a registration', function () {
    Event::fake([AccountEventRecorded::class]);
    $this->mockSocialiteUser('github', ['id' => 'gh-1', 'email' => 'new-oauth@example.com', 'email_verified' => true]);

    app(OAuthCallback::class)('github');

    $user = User::whereEmail('new-oauth@example.com')->firstOrFail();
    Event::assertDispatched(AccountEventRecorded::class, fn (AccountEventRecorded $event) => $event->user->is($user) && $event->type === AccountEvent::LoggedIn && $event->details['method'] === 'oauth_register'
        && $event->type->describe($event->details) === 'Registered with GitHub');
});

test('logging in with a provider does not remember the browser', function () {
    $this->mockSocialiteUser('github', ['id' => 'gh-1', 'email' => 'new-oauth@example.com', 'email_verified' => true]);

    app(OAuthCallback::class)('github');

    expect(app('cookie')->queued(Guardian::auth()->getRecallerName()))->toBeNull();
});

it('logs in a previously linked user', function () {
    $this->mockSocialiteUser('github', ['id' => 'gh-2', 'email' => 'linked@example.com', 'email_verified' => true]);
    app(OAuthCallback::class)('github');

    $user = User::whereEmail('linked@example.com')->firstOrFail();
    expect(Guardian::user()->is($user))->toBeTrue();
    $this->assertDatabaseHas('guardian_oauth_identities', ['provider_user_id' => 'gh-2']);

    Guardian::auth()->logout();

    $this->mockSocialiteUser('github', ['id' => 'gh-2', 'email' => 'linked@example.com', 'email_verified' => true]);
    app(OAuthCallback::class)('github');

    expect(Guardian::user()->is($user))->toBeTrue();
    $this->assertDatabaseCount('guardian_oauth_identities', 1);
});

test('a verified provider e-mail marks the new user as verified', function () {
    $oauthUser = $this->mockSocialiteUser('github', ['id' => 'gh-verified', 'email' => 'verified@example.com']);
    $oauthUser->setRaw(['email_verified' => true]);

    app(OAuthCallback::class)('github');

    $user = User::whereEmail('verified@example.com')->firstOrFail();
    expect($user->email_verified_at)->not->toBeNull();
});

test('a provider user without raw claims is not given an account', function () {
    // Nothing says the e-mail is verified, so it could be the e-mail of someone else.
    $this->mockContractOnlySocialiteUser('github', 'gh-raw', 'no-claims@example.com');

    try {
        app(OAuthCallback::class)('github');
        $this->fail('An account was created for an e-mail the provider did not verify.');
    } catch (OAuthException $exception) {
        expect($exception->errors())->toBe(OAuthException::emailNotVerified()->errors());
    }

    $this->assertDatabaseMissing('users', ['email' => 'no-claims@example.com']);
});

test('an unverified provider e-mail is not given an account', function () {
    $this->mockSocialiteUser('github', ['id' => 'gh-unverified', 'email' => 'someone-else@example.com', 'email_verified' => false]);

    $this->expectException(OAuthException::class);

    try {
        app(OAuthCallback::class)('github');
    } finally {
        $this->assertDatabaseMissing('users', ['email' => 'someone-else@example.com']);
    }
});

test('a blocked user with an already linked identity is rejected', function () {
    $user = $this->createUser(['can_access' => false]);
    app(OAuthIdentities::class)->link(Guardian::getCurrentOrDefaultFortress(), $user, 'github', 'gh-1');

    $this->mockSocialiteUser('github', ['id' => 'gh-1', 'email' => $user->email]);

    expect(fn () => app(OAuthCallback::class)('github'))
        ->toThrow(OAuthException::class, OAuthException::cannotAccess()->getMessage());
});

it('throws for a disabled provider', function () {
    $this->mockSocialiteUser('github', ['id' => 'gh-4']);

    expect(fn () => app(OAuthCallback::class)('gitlab'))
        ->toThrow(OAuthException::class, OAuthException::providerNotEnabled()->getMessage());
});

test('a blank provider user id is rejected', function () {
    $this->mockSocialiteUser('github', ['id' => '']);

    expect(fn () => app(OAuthCallback::class)('github'))
        ->toThrow(OAuthException::class, OAuthException::unableToAuthenticate()->getMessage());
});

it('cannot create a user without an e-mail from the provider', function () {
    $this->mockSocialiteUser('github', ['id' => 'gh-1', 'email' => '']);

    expect(fn () => app(OAuthCallback::class)('github'))
        ->toThrow(OAuthException::class, OAuthException::noAccountFound()->getMessage());
});

test('storing the identity does nothing for a non model authenticatable', function () {
    $method = new ReflectionMethod(OAuthCallback::class, 'storeIdentity');

    $oauthUser = $this->fakeSocialiteUser(['id' => 'nm-1', 'email' => 'nm@example.com']);

    $method->invoke(app(OAuthCallback::class), 'github', 'nm-1', $oauthUser, new GenericUser(['id' => 1]));

    $this->assertDatabaseCount('guardian_oauth_identities', 0);
});

test('storing the identity turns a query exception into an identity already linked', function () {
    // A concurrent insert that the checks of link() cannot catch.
    $identities = Mockery::mock(OAuthIdentities::class);
    $identities->shouldReceive('link')->once()->andThrow(
        new QueryException('sqlite', 'insert into "guardian_oauth_identities" ...', [], new PDOException('UNIQUE constraint failed'))
    );
    $identities->shouldReceive('findAuthenticatableId')->andReturnNull();
    $this->app->instance(OAuthIdentities::class, $identities);

    $this->mockSocialiteUser('github', ['id' => 'qe-1', 'email' => 'qe@example.com', 'email_verified' => true]);

    try {
        app(OAuthCallback::class)('github');
        $this->fail('The concurrent link was not reported.');
    } catch (OAuthException $exception) {
        expect($exception->getMessage())->toBe(OAuthException::identityAlreadyLinked()->getMessage());
        $this->assertGuest();
    }
});

test('a new user whose identity fails to link is not created', function () {
    Event::fake([Registered::class]);
    $identities = Mockery::mock(OAuthIdentities::class);
    $identities->shouldReceive('link')->once()->andThrow(
        new QueryException('sqlite', 'insert into "guardian_oauth_identities" ...', [], new PDOException('UNIQUE constraint failed'))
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
});
