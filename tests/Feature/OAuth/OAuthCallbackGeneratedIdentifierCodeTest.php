<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Flow\PostAuthenticationFlowResult;
use Datalogix\Guardian\Testing\Fixtures\User;
use Datalogix\GuardianOAuth\Actions\OAuthCallback;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Tests\Feature\OAuth\Concerns\MocksSocialite;
use Datalogix\GuardianOAuth\Tests\Fixtures\StrictIdentifier;

use function Orchestra\Testbench\Pest\defineEnvironment;

// A login made up for a new user follows the rules and the normalization of the identifier.

pest()->group('socialite');

uses(MocksSocialite::class);

defineEnvironment(function ($app) {
    Guardian::registerIdentifiers(StrictIdentifier::class);

    // Like packageMigrationPaths(): on booting, once the users table exists and before the fortresses are registered.
    $app->booting(fn () => (require dirname(__DIR__, 2).'/Fixtures/migrations/0000_00_00_000001_add_strict_identifiers_to_users_table.php')->up());

    $this->withFortresses(fn (): array => [Fortress::make()->basic()->identifierType(StrictIdentifier::Code)->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github'], createUserIfMissing: true))]);
});

test('the identifier made up is normalized before it is checked and kept', function () {
    $this->mockSocialiteUser('github', ['id' => 'gh-code', 'email' => 'code@example.com', 'nickname' => 'testuser', 'email_verified' => true]);

    expect(app(OAuthCallback::class)('github'))->toEqual(PostAuthenticationFlowResult::authenticated());

    expect(User::whereEmail('code@example.com')->firstOrFail()->code)->toStartWith('TESTUSER');
});

test('an identifier another user has once normalized is not made up', function () {
    $taken = 'TESTUSER'.strtoupper(substr(sha1('gh-taken'), 0, 6));
    $this->createUser(['code' => $taken]);

    $this->mockSocialiteUser('github', ['id' => 'gh-taken', 'email' => 'taken@example.com', 'nickname' => 'testuser', 'email_verified' => true]);

    app(OAuthCallback::class)('github');

    $code = User::whereEmail('taken@example.com')->firstOrFail()->code;
    expect($code)->not->toBe($taken);
    expect($code)->toStartWith('TESTUSER');
});
