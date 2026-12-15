<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Events\AccountEventRecorded;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianOAuth\Actions\UnlinkOAuthProvider;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Tests\Concerns\ManagesOAuthConnections;
use Illuminate\Support\Facades\Event;

use function Orchestra\Testbench\Pest\defineEnvironment;

pest()->group('socialite');

uses(ManagesOAuthConnections::class);

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->passwordReset(false)->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github'], oauthConnections: true))
        ->loginMethod('email-login', fn () => true)]);
});

beforeEach(function () {
    Event::fake([AccountEventRecorded::class]);
});

test('the only provider is unlinked while a way of another plugin logs in', function () {
    $user = $this->loggedInAndConfirmed();
    Guardian::markPasswordConfirmed(method: 'oauth');
    $this->link($user, 'github', 'gh-1');

    expect(app(UnlinkOAuthProvider::class)($user, 'github'))->toBeTrue();
});
