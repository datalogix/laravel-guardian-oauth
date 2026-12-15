<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Enums\Identifier;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Testing\Fixtures\User;
use Datalogix\GuardianOAuth\Actions\OAuthCallback;
use Datalogix\GuardianOAuth\Exceptions\OAuthException;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Tests\Feature\OAuth\Concerns\MocksSocialite;
use Illuminate\Support\Facades\DB;

use function Orchestra\Testbench\Pest\defineEnvironment;

pest()->group('socialite');

uses(MocksSocialite::class);

// Without a transaction, a row inserted during the registration stays, like another request's.
defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->identifierType(Identifier::Username)->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github'], createUserIfMissing: true))->databaseTransactions(false)]);
});

test('a username taken in the meantime fails the login without blaming the e-mail', function () {
    // Another request takes the generated username between the lookup and the insert.
    User::creating(fn (User $user) => DB::table('users')->insert([
        'name' => 'Racer',
        'email' => 'someone-else@example.com',
        'username' => $user->username,
        'password' => 'x',
    ]));

    $this->mockSocialiteUser('github', ['id' => 'gh-race', 'email' => 'race@example.com', 'nickname' => 'racer', 'email_verified' => true]);

    try {
        app(OAuthCallback::class)('github');
        $this->fail('The duplicate username was accepted.');
    } catch (OAuthException $exception) {
        expect($exception->getMessage())->toBe(OAuthException::unableToAuthenticate()->getMessage());
        $this->assertGuest();
    }
});
