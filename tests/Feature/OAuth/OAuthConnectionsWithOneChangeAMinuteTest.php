<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Events\AccountEventRecorded;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianOAuth\Framework\Livewire\Pages\OAuthConnections;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthIdentities;
use Datalogix\GuardianOAuth\Tests\Concerns\ManagesOAuthConnections;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;

use function Orchestra\Testbench\Pest\defineEnvironment;

pest()->group('socialite', 'livewire');

uses(ManagesOAuthConnections::class);

defineEnvironment(function ($app) {
    $app['config']->set('services.google', ['client_id' => 'test-google-client-id', 'client_secret' => 'test-google-client-secret']);

    $this->withFortresses(fn (): array => [Fortress::make()->basic()->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github', 'google'], oauthConnections: true, oauthConnectionsMaxAttempts: 1))]);
});

beforeEach(function () {
    Event::fake([AccountEventRecorded::class]);
});

test('the Livewire page limits the unlinks like the routes of the page', function () {
    $user = $this->loggedInAndConfirmed();
    $this->link($user, 'github', 'gh-1');
    $this->link($user, 'google', 'go-1');

    Livewire::test(OAuthConnections::class)->call('unlink', 'github')->assertRedirect(url('/account/connections'));
    Livewire::test(OAuthConnections::class)->call('unlink', 'google')->assertHasErrors('oauth');

    expect(app(OAuthIdentities::class)->linkedTo(Guardian::getCurrentOrDefaultFortress(), $user))->toHaveKey('google');
});
