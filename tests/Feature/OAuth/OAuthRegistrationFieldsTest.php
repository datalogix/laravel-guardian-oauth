<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Flow\PostAuthenticationFlowResult;
use Datalogix\GuardianOAuth\Actions\CompleteOAuthRegistration;
use Datalogix\GuardianOAuth\Framework\Livewire\Pages\OAuthCompleteRegistration;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Tests\Concerns\RegistersWithOAuthFields;
use Datalogix\GuardianOAuth\Tests\Feature\OAuth\Concerns\MocksSocialite;
use Livewire\Livewire;

use function Orchestra\Testbench\Pest\defineEnvironment;

// The fields of `registrationField()`, like accepting the terms, are asked of users registering with a provider too.

uses(MocksSocialite::class, RegistersWithOAuthFields::class);

pest()->group('socialite');

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [$this->withRegistrationFields(Fortress::make()->basic())]);
});

test('a new user completes the registration instead of skipping the fields', function () {
    $result = $this->loginWithGitHubAskingFields();

    expect($result)->toEqual(PostAuthenticationFlowResult::pending('oauth-registration'));
    $this->assertDatabaseMissing('users', ['email' => 'fields@example.com']);
    $this->assertGuest();
    // The e-mail is the login: there is nothing else to type.
    expect(CompleteOAuthRegistration::asksIdentifierFor())->toBeFalse();
});

test('the page validates the fields and not the login', function () {
    $this->loginWithGitHubAskingFields();

    $rules = CompleteOAuthRegistration::rules();

    expect($rules)->not->toHaveKey('identifier')
        ->and($rules['fields.terms'])->toBe(['accepted']);
});

test('the fields are saved like on registering', function () {
    $this->loginWithGitHubAskingFields();

    $result = app(CompleteOAuthRegistration::class)(['fields' => ['terms' => true, 'cnpj' => '123', 'other' => 'ignored']]);

    expect($result)->toEqual(PostAuthenticationFlowResult::authenticated());
    $this->assertDatabaseHas('users', ['email' => 'fields@example.com', 'cnpj' => '123']);
    expect($this->accepted)->toBe([['user' => 'fields@example.com', 'value' => true]]);
    $this->assertDatabaseHas('guardian_oauth_identities', ['provider_user_id' => 'gh-fields']);
    expect(Guardian::isAuthenticated())->toBeTrue()
        ->and(OAuthPlugin::get()->hasPendingOAuthRegistration())->toBeFalse();
});

test('the livewire page refuses the registration until the terms are accepted', function () {
    $this->loginWithGitHubAskingFields();

    Livewire::test(OAuthCompleteRegistration::class)
        ->assertSet('fields', ['terms' => null, 'cnpj' => null])
        ->call('submit')
        ->assertHasErrors('fields.terms')
        ->set('fields.terms', true)
        ->call('submit')
        ->assertHasNoErrors();

    expect(Guardian::isAuthenticated())->toBeTrue()
        ->and($this->accepted)->toHaveCount(1);
})->group('livewire');
