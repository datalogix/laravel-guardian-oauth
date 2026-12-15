<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Events\AccountEventRecorded;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianOAuth\Actions\UnlinkOAuthProvider;
use Datalogix\GuardianOAuth\Exceptions\OAuthException;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthIdentities;
use Datalogix\GuardianOAuth\Tests\Concerns\ManagesOAuthConnections;
use Illuminate\Support\Facades\Event;

use function Orchestra\Testbench\Pest\defineEnvironment;

pest()->group('socialite');

uses(ManagesOAuthConnections::class);

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->passwordReset(false)->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github'], oauthConnections: true))]);
});

beforeEach(function () {
    Event::fake([AccountEventRecorded::class]);
});

test('the only way to log in is kept without a password reset', function () {
    $user = $this->loggedInAndConfirmed();
    // Confirmed with the provider: the password may be one nobody knows.
    Guardian::markPasswordConfirmed(method: 'oauth');
    $this->link($user, 'github', 'gh-1');

    expect(fn () => app(UnlinkOAuthProvider::class)($user, 'github'))->toThrow(OAuthException::class);
});

test('the only provider is unlinked by a user who just confirmed with the password', function () {
    $user = $this->loggedInAndConfirmed();
    $this->link($user, 'github', 'gh-1');

    expect(app(UnlinkOAuthProvider::class)($user, 'github'))->toBeTrue();
    expect(app(OAuthIdentities::class)->linkedTo(Guardian::getCurrentOrDefaultFortress(), $user))->toBe([]);
});

test('a provider the fortress no longer offers does not count as a way to log in', function () {
    $user = $this->loggedInAndConfirmed();
    Guardian::markPasswordConfirmed(method: 'oauth');
    $this->link($user, 'github', 'gh-1');
    $this->link($user, 'facebook', 'fb-1');

    expect(fn () => app(UnlinkOAuthProvider::class)($user, 'github'))->toThrow(OAuthException::class);
});

test('a provider the fortress no longer offers can be unlinked', function () {
    $user = $this->loggedInAndConfirmed();
    $this->link($user, 'github', 'gh-1');
    $this->link($user, 'facebook', 'fb-1');

    expect(app(UnlinkOAuthProvider::class)($user, 'facebook'))->toBeTrue();
});
