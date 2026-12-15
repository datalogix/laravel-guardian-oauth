<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Events\AccountEventRecorded;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthIdentities;
use Datalogix\GuardianOAuth\Tests\Concerns\ManagesOAuthConnections;
use Datalogix\GuardianOAuth\Tests\Fixtures\RedirectIfTermsNotAccepted;
use Illuminate\Support\Facades\Event;

use function Orchestra\Testbench\Pest\defineEnvironment;

pest()->group('socialite');

uses(ManagesOAuthConnections::class);

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->emailVerification(isRequired: false)->authenticatedMiddleware('terms', RedirectIfTermsNotAccepted::class)->plugin(OAuthPlugin::make(providers: ['github'], oauthConnections: true))]);
});

beforeEach(function () {
    Event::fake([AccountEventRecorded::class]);
});

test('a user the authenticated pages hold back cannot finish linking', function () {
    $user = $this->loggedInAndConfirmed();
    $this->startLinking(account: ['id' => 'gh-42', 'email' => 'someone@github.test']);

    $user->forceFill(['name' => 'Needs Terms'])->save();

    $this->get(OAuthPlugin::get()->getOAuthFeature()->getCallbackUrl('github'))->assertRedirect(url('/terms'));

    expect(app(OAuthIdentities::class)->linkedTo(Guardian::getCurrentOrDefaultFortress(), $user))->toBe([]);
});
