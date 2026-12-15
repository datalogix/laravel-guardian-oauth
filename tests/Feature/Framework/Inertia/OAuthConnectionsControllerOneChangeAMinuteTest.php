<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\Framework\Inertia;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthIdentities;

use function Orchestra\Testbench\Pest\defineEnvironment;

pest()->group('socialite');

defineEnvironment(function ($app) {
    $app['config']->set('services.google', ['client_id' => 'test-google-client-id', 'client_secret' => 'test-google-client-secret']);

    $this->withFortresses(fn (): array => [Fortress::make()->inertia()->basic()->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github', 'google'], oauthConnections: true, oauthConnectionsMaxAttempts: 1))->default()]);
});

test('unlink is limited like the livewire page', function () {
    $user = $this->createUser();
    app(OAuthIdentities::class)->link(Guardian::getCurrentOrDefaultFortress(), $user, 'github', 'gh-1', 'me@github.test');
    $this->actingAs($user);
    app(OAuthIdentities::class)->link(Guardian::getCurrentOrDefaultFortress(), $user, 'google', 'go-1');
    Guardian::markPasswordConfirmed();

    $this->inertiaDelete('/account/connections/github')->assertRedirect(url('/account/connections'));
    $this->from('/account/connections')->inertiaDelete('/account/connections/google')->assertSessionHasErrors('oauth');

    expect(app(OAuthIdentities::class)->linkedTo(Guardian::getCurrentOrDefaultFortress(), $user))->toHaveKey('google');
});
