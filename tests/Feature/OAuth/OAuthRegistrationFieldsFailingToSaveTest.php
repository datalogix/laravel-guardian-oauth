<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianOAuth\Actions\CompleteOAuthRegistration;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Tests\Concerns\RegistersWithOAuthFields;
use Datalogix\GuardianOAuth\Tests\Feature\OAuth\Concerns\MocksSocialite;
use RuntimeException;

use function Orchestra\Testbench\Pest\defineEnvironment;

uses(MocksSocialite::class, RegistersWithOAuthFields::class);

pest()->group('socialite');

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->emailVerification(isRequired: false)
        ->registrationField('terms', ['accepted'], save: fn () => throw new RuntimeException('could not keep the acceptance'))
        ->plugin(OAuthPlugin::make(providers: ['github'], createUserIfMissing: true))]);
});

test('a field failing to save creates no user and links nothing', function () {
    $this->loginWithGitHubAskingFields();

    try {
        app(CompleteOAuthRegistration::class)(['fields' => ['terms' => true]]);
        $this->fail('The failing field was ignored.');
    } catch (RuntimeException) {
        $this->assertDatabaseMissing('users', ['email' => 'fields@example.com']);
        $this->assertDatabaseMissing('guardian_oauth_identities', ['provider_user_id' => 'gh-fields']);
    }
});
