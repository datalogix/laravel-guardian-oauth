<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Enums\Identifier;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Support\Flow\PostAuthenticationFlowResult;
use Datalogix\Guardian\Testing\Fixtures\User;
use Datalogix\GuardianOAuth\Actions\OAuthCallback;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Tests\Feature\OAuth\Concerns\MocksSocialite;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

use function Orchestra\Testbench\Pest\defineEnvironment;

pest()->group('socialite');

uses(MocksSocialite::class);

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->identifierType(Identifier::Username)->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github'], createUserIfMissing: true, storeTokens: true))]);
});

afterEach(function () {
    Str::createRandomStringsNormally();
});

it('generates a username for a new user and stores the OAuth tokens', function () {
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

    expect($result)->toEqual(PostAuthenticationFlowResult::authenticated());

    $user = User::whereEmail('newbie@example.com')->firstOrFail();
    expect($user->username)->not->toBeEmpty();
    // What logging in with it accepts.
    expect(Validator::make(['identifier' => $user->username], ['identifier' => Identifier::Username->rules()])->passes())->toBeTrue();

    $identity = DB::table('guardian_oauth_identities')->where('provider_user_id', 'gh-1')->first();
    expect($identity->access_token)->not->toBeNull();
    expect($identity->refresh_token)->not->toBeNull();
    expect($identity->token_expires_at)->not->toBeNull();
});

test('the username is derived from the best available source', function (array $attributes, string $prefix) {
    $this->mockSocialiteUser('github', ['id' => 'gh-source', ...$attributes, 'email_verified' => true]);

    app(OAuthCallback::class)('github');

    expect(User::whereEmail($attributes['email'])->firstOrFail()->username)->toStartWith($prefix);
})->with([
    'the nickname' => [['nickname' => 'The.Nick', 'name' => 'Full Name', 'email' => 'mail@example.com'], 'thenick'],
    'the name without a nickname' => [['nickname' => null, 'name' => 'Full Name', 'email' => 'mail@example.com'], 'fullname'],
    'the e-mail without a nickname or name' => [['nickname' => null, 'name' => null, 'email' => 'mail.box@example.com'], 'mailbox'],
    'the provider when nothing is usable' => [['nickname' => '***', 'name' => null, 'email' => 'x@example.com'], 'github'],
]);

it('retries with a random suffix when the deterministic username is taken', function () {
    // Takes the deterministic username, forcing the random retries.
    $this->createUser(['username' => 'testuser20aed8']);

    $this->mockSocialiteUser('github', ['id' => 'gh-retry-1', 'email' => 'retry@example.com', 'nickname' => 'testuser', 'email_verified' => true]);

    $result = app(OAuthCallback::class)('github');

    expect($result)->toEqual(PostAuthenticationFlowResult::authenticated());

    $user = User::whereEmail('retry@example.com')->firstOrFail();
    expect($user->username)->not->toBe('testuser20aed8');
    expect($user->username)->toStartWith('testuser');
});

it('falls back to a fully random username once every retry collides', function () {
    // Every retry collides too, forcing the fully random fallback.
    $deterministic = 'testuser'.Str::lower(substr(sha1('gh-exhaust-1'), 0, 6));
    $this->createUser(['username' => $deterministic]);

    Str::createRandomStringsUsing(fn () => 'zzzzzz');
    $this->createUser(['username' => 'testuserzzzzzz']);

    $this->mockSocialiteUser('github', ['id' => 'gh-exhaust-1', 'email' => 'exhaust@example.com', 'nickname' => 'testuser', 'email_verified' => true]);

    $result = app(OAuthCallback::class)('github');

    expect($result)->toEqual(PostAuthenticationFlowResult::authenticated());

    $user = User::whereEmail('exhaust@example.com')->firstOrFail();
    expect($user->username)->toStartWith('user');
    expect($user->username)->not->toStartWith('testuser');
});
