<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Enums\Identifier;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Testing\Fixtures\User;
use Datalogix\GuardianOAuth\Actions\CompleteOAuthRegistration;
use Datalogix\GuardianOAuth\Tests\Concerns\RegistersWithOAuthFields;
use Datalogix\GuardianOAuth\Tests\Feature\OAuth\Concerns\MocksSocialite;

use function Orchestra\Testbench\Pest\defineEnvironment;

uses(MocksSocialite::class, RegistersWithOAuthFields::class);

pest()->group('socialite');

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [$this->withRegistrationFields(Fortress::make()->basic()->identifierType(Identifier::Username))]);
});

test('a username is still made up after the fields', function () {
    $this->loginWithGitHubAskingFields();

    expect(CompleteOAuthRegistration::asksIdentifierFor())->toBeFalse();

    app(CompleteOAuthRegistration::class)(['fields' => ['terms' => true]]);

    expect(User::whereEmail('fields@example.com')->firstOrFail()->username)->toStartWith('fielder');
});
