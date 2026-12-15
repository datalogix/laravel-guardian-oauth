<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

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
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github'], createUserIfMissing: true))->databaseTransactions(false)]);
});

test('an account created with the same e-mail in the meantime is reported as existing', function () {
    // Another request creates the account between the lookup and the insert.
    User::creating(fn (User $user) => DB::table('users')->insert([
        'name' => 'Racer',
        'email' => $user->email,
        'password' => 'x',
    ]));

    $this->mockSocialiteUser('github', ['id' => 'gh-race', 'email' => 'race@example.com', 'email_verified' => true]);

    try {
        app(OAuthCallback::class)('github');
        $this->fail('The duplicate account was created.');
    } catch (OAuthException $exception) {
        expect($exception->getMessage())->toBe(OAuthException::emailAlreadyExists()->getMessage());
        $this->assertGuest();
    }
});
