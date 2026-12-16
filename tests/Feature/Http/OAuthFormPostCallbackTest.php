<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\Http;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthIdentities;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GithubProvider;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github']))]);
});

/**
 * Socialite's GitHub driver, made for each request as in production, answered by a fake GitHub.
 *
 * @param  array<int, array<string, mixed>>  $history
 */
function fakeGitHub(array &$history): void
{
    $handler = HandlerStack::create(new MockHandler([
        new Response(200, [], (string) json_encode(['access_token' => 'the-token'])),
        new Response(200, [], (string) json_encode(['id' => 1, 'node_id' => 'n1', 'login' => 'ana', 'name' => 'Ana', 'avatar_url' => null])),
        new Response(200, [], (string) json_encode([['email' => 'ana@example.com', 'primary' => true, 'verified' => true]])),
    ]));
    $handler->push(Middleware::history($history));

    Socialite::extend('github', fn () => Socialite::buildProvider(GithubProvider::class, config('services.github'))->setHttpClient(new Client(['handler' => $handler])));
}

/**
 * Goes to GitHub, which posts the callback back with the given state.
 */
function postTheCallbackFromGitHub(?string $state = null): string
{
    Socialite::forgetDrivers();
    parse_str((string) parse_url((string) test()->get(OAuthPlugin::get()->getOAuthFeature()->getRedirectUrl('github'))->headers->get('Location'), PHP_URL_QUERY), $query);
    Socialite::forgetDrivers();

    return (string) test()->post('/oauth/github/callback', ['code' => 'the-code', 'state' => $state ?? $query['state']])->headers->get('Location');
}

test('a posted callback keeps the state and the pkce verifier of the session', function () {
    $history = [];
    fakeGitHub($history);
    $user = $this->createUser(['email' => 'ana@example.com']);
    app(OAuthIdentities::class)->link(Guardian::getCurrentOrDefaultFortress(), $user, 'github', '1');

    $location = postTheCallbackFromGitHub();
    $verifier = session('code_verifier');
    Socialite::forgetDrivers();

    $this->get($location)->assertSessionHasNoErrors();

    parse_str((string) $history[0]['request']->getBody(), $tokenRequest);
    expect(Guardian::user()?->getKey())->toBe($user->getKey())
        ->and($tokenRequest)->toMatchArray(['code' => 'the-code', 'code_verifier' => $verifier]);
});

test('a posted callback with another state fails', function () {
    $history = [];
    fakeGitHub($history);

    $location = postTheCallbackFromGitHub('another-state');
    Socialite::forgetDrivers();

    $this->get($location)->assertSessionHasErrors('oauth');

    expect($history)->toBe([])
        ->and(Guardian::isAuthenticated())->toBeFalse();
});
