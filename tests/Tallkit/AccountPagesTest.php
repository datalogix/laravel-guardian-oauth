<?php

namespace Datalogix\GuardianOAuth\Tests\Tallkit;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianOAuth\Http\Responses\OAuthConnectionsResponse;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthIdentities;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Notification;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [
        Fortress::make()->product()->default()
            ->emailVerification(isRequired: false)
            ->plugin(OAuthPlugin::make(providers: ['github'], oauthConnections: true)),
    ]);
});

beforeEach(function () {
    Notification::fake();
});

test('confirm password offers the linked provider', function () {
    $user = $this->loginNewUser(['email' => 'me@example.com']);
    app(OAuthIdentities::class)->link(Guardian::getCurrentOrDefaultFortress(), $user, 'github', 'gh-1');

    $this->assertRendersInBothLanguages(fn () => $this->get('/confirm-password'), [
        'Confirm your password',
        'Or confirm with',
    ], ['GitHub']);
});

test('confirming with a provider posts a form with the csrf token', function () {
    $this->withSession(['_token' => 'the-csrf-token']);
    $user = $this->loginNewUser(['email' => 'me@example.com']);
    app(OAuthIdentities::class)->link(Guardian::getCurrentOrDefaultFortress(), $user, 'github', 'gh-1');

    $this->get('/confirm-password')->assertSeeInOrder([
        'Or confirm with',
        '<form method="POST" action="'.url('/oauth/github/confirm').'"',
        'the-csrf-token',
        'type="submit"',
        'GitHub',
        '</form>',
    ], false);
});

test('unlinking a provider asks first', function () {
    $user = $this->loginNewUser(['email' => 'me@example.com']);
    app(OAuthIdentities::class)->link(Guardian::getCurrentOrDefaultFortress(), $user, 'github', 'gh-1');

    $this->get('/account/connections')
        ->assertSee('$tallkit.confirm(', false)
        ->assertSee(__('Unlink your :provider account?', ['provider' => 'GitHub']), false)
        ->assertDontSee('wire:confirm', false);
});

test('linking a provider posts a form with the csrf token', function () {
    $this->withSession(['_token' => 'the-csrf-token']);
    $this->loginNewUser(['email' => 'me@example.com']);

    $this->get('/account/connections')->assertSeeInOrder([
        '<form method="POST" action="'.url('/account/connections/github/link').'"',
        'the-csrf-token',
        'type="submit"',
        'Link account',
        '</form>',
    ], false);
});

test('connected accounts', function () {
    $this->loginNewUser(['email' => 'me@example.com']);

    $this->assertRendersInBothLanguages(fn () => $this->get('/account/connections'), [
        'Connected accounts',
        'Not linked',
        'Link account',
    ], ['GitHub']);
});

test('connected accounts show that an account was linked or unlinked', function (bool $linked, string $message) {
    // tallkit alerts only once the session has started, as it has on a request.
    $this->withSession([]);
    $this->loginNewUser(['email' => 'me@example.com']);
    (new OAuthConnectionsResponse('github', $linked))->toResponse(request());

    $this->get('/account/connections')->assertOk()
        ->assertSeeInOrder(['<h1', 'data-tallkit-alert', $message, 'Link account'], false);
})->with([
    'linked' => [true, 'Your GitHub account was linked.'],
    'unlinked' => [false, 'Your GitHub account was unlinked.'],
]);

test('the slots of connected accounts are placed like those of the inertia page', function () {
    $this->loginNewUser(['email' => 'me@example.com']);
    Guardian::getCurrentOrDefaultFortress()
        ->slot('oauth-connections.before', 'before', livewire: fn () => '<p>slot: before</p>')
        ->slot('oauth-connections.after', 'after', livewire: fn () => '<p>slot: after</p>');

    $this->get('/account/connections')->assertOk()->assertSeeInOrder([
        'Connected accounts',
        'slot: before',
        'Link account',
        'slot: after',
    ], false);
});

test('a connection has the icon of its driver', function () {
    $this->loginNewUser(['email' => 'me@example.com']);

    $this->get('/account/connections')->assertOk()
        ->assertSee(strstr(trim(Blade::render('<tk:icon name="logos:github-icon" />')), 'viewBox='), false);
});
