<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\PendingOAuthRegistrationManager;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->plugin(OAuthPlugin::make(providers: ['github']))]);
});

beforeEach(function () {
    $this->manager = app(PendingOAuthRegistrationManager::class);
    $this->fortress = Guardian::getCurrentOrDefaultFortress();
});

it('starts and gets a pending registration', function () {
    $this->manager->start(
        $this->fortress,
        provider: 'github',
        providerUserId: 'gh-1',
        email: 'pending@example.com',
        name: 'Pending',
        avatar: 'https://example.com/a.png',
    );

    $session = $this->manager->get($this->fortress);

    expect($session['provider'])->toBe('github')
        ->and($session['provider_user_id'])->toBe('gh-1')
        ->and($session['email'])->toBe('pending@example.com');
});

it('gets null when nothing is pending', function () {
    expect($this->manager->get($this->fortress))->toBeNull();
});

it('forgets the session on clear', function () {
    $this->manager->start($this->fortress, 'github', 'gh-2', null, null, null);

    $this->manager->clear($this->fortress);

    expect($this->manager->get($this->fortress))->toBeNull();
});

test('the tokens of the provider are not readable in the session store', function () {
    $this->manager->start(
        $this->fortress, 'github', 'gh-3', 'tokens@example.com', null, null,
        accessToken: 'access-token-value',
        refreshToken: 'refresh-token-value',
    );

    $stored = json_encode(session()->all());
    expect($stored)->not->toContain('access-token-value')
        ->and($stored)->not->toContain('refresh-token-value');

    $session = $this->manager->get($this->fortress);
    expect($session['access_token'])->toBe('access-token-value')
        ->and($session['refresh_token'])->toBe('refresh-token-value');
});

test('a token that cannot be decrypted is dropped', function () {
    // For instance one stored before an APP_KEY rotation.
    $this->manager->start($this->fortress, 'github', 'gh-4', null, null, null, accessToken: 'access-token-value');
    $key = OAuthPlugin::for($this->fortress)->getPendingOAuthRegistrationSessionKey();
    session()->put($key, [...session()->get($key), 'access_token' => 'not-encrypted']);

    $session = $this->manager->get($this->fortress);

    expect($session['access_token'])->toBeNull()
        ->and($session['provider_user_id'])->toBe('gh-4');
});
