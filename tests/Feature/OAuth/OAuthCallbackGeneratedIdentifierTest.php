<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Flow\PostAuthenticationFlowResult;
use Datalogix\GuardianOAuth\Actions\CompleteOAuthRegistration;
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

    $this->withFortresses(fn (): array => [Fortress::make()->basic()->identifierType(StrictIdentifier::Handle)->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github'], createUserIfMissing: true))]);
});

test('an identifier the rules refuse is asked for instead', function () {
    $this->mockSocialiteUser('github', ['id' => 'gh-strict', 'email' => 'strict@example.com', 'nickname' => 'testuser', 'email_verified' => true]);

    $result = app(OAuthCallback::class)('github');

    expect($result)->toEqual(PostAuthenticationFlowResult::pending('oauth-registration'));
    $this->assertDatabaseMissing('users', ['email' => 'strict@example.com']);
    expect(CompleteOAuthRegistration::asksIdentifierFor())->toBeTrue();

    app(CompleteOAuthRegistration::class)(['identifier' => 'Mine']);

    $this->assertDatabaseHas('users', ['email' => 'strict@example.com', 'handle' => 'mine']);
});
