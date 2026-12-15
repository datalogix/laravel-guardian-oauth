<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Flow\PostAuthenticationFlowResult;
use Datalogix\Guardian\Testing\Fixtures\Enums\CpfIdentifier;
use Datalogix\Guardian\Testing\Fixtures\User;
use Datalogix\GuardianOAuth\Actions\CompleteOAuthRegistration;
use Datalogix\GuardianOAuth\Exceptions\OAuthException;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthIdentities;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Mockery;
use PDOException;

use function Orchestra\Testbench\Pest\defineEnvironment;

pest()->group('socialite');

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->identifierType(CpfIdentifier::Cpf)->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github']))]);
});

function startCompleteRegistrationActionPending(): void
{
    OAuthPlugin::get()->startPendingOAuthRegistration(
        provider: 'github',
        providerUserId: 'gh-100',
        email: 'pending-user@example.com',
        name: 'Pending User',
        avatar: null,
    );
}

it('throws without a pending registration', function () {
    expect(fn () => app(CompleteOAuthRegistration::class)(['identifier' => '529.982.247-25']))
        ->toThrow(OAuthException::class, OAuthException::registrationNotPending()->getMessage());
});

it('creates the user and links the identity', function () {
    startCompleteRegistrationActionPending();

    $result = app(CompleteOAuthRegistration::class)(['identifier' => '529.982.247-25']);

    expect($result)->toEqual(PostAuthenticationFlowResult::authenticated());
    $this->assertDatabaseHas('users', ['email' => 'pending-user@example.com', 'cpf' => '52998224725']);
    // The registration only waited for an e-mail the provider verified.
    expect(User::whereEmail('pending-user@example.com')->firstOrFail()->email_verified_at)->not->toBeNull();
    $this->assertDatabaseHas('guardian_oauth_identities', ['provider_user_id' => 'gh-100']);
    expect(Guardian::isAuthenticated())->toBeTrue()
        ->and(OAuthPlugin::get()->hasPendingOAuthRegistration())->toBeFalse();
});

test('an e-mail registered with meanwhile is told as such', function () {
    startCompleteRegistrationActionPending();
    $this->createUser(['email' => 'pending-user@example.com']);

    expect(fn () => app(CompleteOAuthRegistration::class)(['identifier' => '529.982.247-25']))
        ->toThrow(OAuthException::class, OAuthException::emailAlreadyExists()->getMessage());
});

test('the tokens captured by the provider are kept on the linked identity', function () {
    OAuthPlugin::get()->startPendingOAuthRegistration(
        provider: 'github',
        providerUserId: 'gh-101',
        email: 'with-tokens@example.com',
        name: 'Token User',
        avatar: null,
        accessToken: 'access-token-value',
        refreshToken: 'refresh-token-value',
        tokenExpiresAt: now()->addHour(),
    );

    app(CompleteOAuthRegistration::class)(['identifier' => '529.982.247-25']);

    $identity = DB::table('guardian_oauth_identities')->where('provider_user_id', 'gh-101')->first();
    expect($identity->access_token)->not->toBeNull()
        ->and($identity->refresh_token)->not->toBeNull()
        ->and($identity->token_expires_at)->not->toBeNull();
});

test('the rules validate the identifier field', function () {
    startCompleteRegistrationActionPending();

    $rules = CompleteOAuthRegistration::rules();

    expect($rules)->toHaveKey('identifier');
});

test('a query exception while linking the identity is translated into identity already linked', function () {
    // A concurrent insert that the checks of link() cannot catch.
    OAuthPlugin::get()->startPendingOAuthRegistration(
        provider: 'github',
        providerUserId: 'gh-200',
        email: 'race@example.com',
        name: 'Race User',
        avatar: null,
    );

    $identities = Mockery::mock(OAuthIdentities::class);
    $identities->shouldReceive('link')->once()->andThrow(
        new QueryException('sqlite', 'insert into "guardian_oauth_identities" ...', [], new PDOException('UNIQUE constraint failed'))
    );
    $this->app->instance(OAuthIdentities::class, $identities);

    expect(fn () => app(CompleteOAuthRegistration::class)(['identifier' => '529.982.247-25']))
        ->toThrow(OAuthException::class, OAuthException::identityAlreadyLinked()->getMessage());
});

test('an identifier that can no longer be made up is refused', function () {
    OAuthPlugin::get()->startPendingOAuthRegistration(
        provider: 'github',
        providerUserId: 'gh-300',
        email: 'made-up@example.com',
        name: 'Made Up',
        avatar: null,
        asksIdentifier: false,
    );

    expect(fn () => app(CompleteOAuthRegistration::class)())
        ->toThrow(OAuthException::class, OAuthException::unableToAuthenticate()->getMessage());
});
