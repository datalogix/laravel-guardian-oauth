<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthIdentities;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(oauthConnections: true, providers: [
        'github' => ['with' => ['allow_signup' => 'false'], 'reauthenticate' => ['prompt' => 'login', 'max_age' => '0']],
    ]))]);
});

/**
 * @return array<string, string>
 */
function queryOfTheProviderRedirect(string $location): array
{
    parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

    return $query;
}

test('confirming the password asks the provider to authenticate the user again', function () {
    $user = $this->createUser();
    app(OAuthIdentities::class)->link(Guardian::getCurrentOrDefaultFortress(), $user, 'github', 'gh-1');
    $this->actingAs($user);

    $query = queryOfTheProviderRedirect($this->post(OAuthPlugin::get()->getOAuthFeature()->getConfirmUrl('github'))->headers->get('Location'));

    expect($query)->toMatchArray(['prompt' => 'login', 'max_age' => '0', 'allow_signup' => 'false'])
        ->and($query)->toHaveKeys(['state', 'code_challenge']);
});

test('logging in does not ask the provider to authenticate the user again', function () {
    $query = queryOfTheProviderRedirect($this->get(OAuthPlugin::get()->getOAuthFeature()->getRedirectUrl('github'))->headers->get('Location'));

    expect($query)->toMatchArray(['allow_signup' => 'false'])
        ->and($query)->not->toHaveKeys(['prompt', 'max_age']);
});

test('linking a provider does not ask it to authenticate the user again', function () {
    $this->actingAs($this->createUser());
    Guardian::markPasswordConfirmed();

    $query = queryOfTheProviderRedirect($this->post(OAuthPlugin::get()->getOAuthConnectionsFeature()->getLinkUrl('github'))->headers->get('Location'));

    expect($query)->toMatchArray(['allow_signup' => 'false'])
        ->and($query)->not->toHaveKeys(['prompt', 'max_age']);
});
