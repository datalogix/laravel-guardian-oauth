<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Testing\Fixtures\Plugins\DashboardPlugin;
use Datalogix\GuardianOAuth\OAuthPlugin;

use function Orchestra\Testbench\Pest\defineEnvironment;

pest()->group('socialite');

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->plugin(DashboardPlugin::make())->plugin(OAuthPlugin::make(providers: ['github'], oauthConnections: true))]);
});

test('the page is listed among the core ones', function () {
    $pages = Guardian::getAuthenticatedPages();

    expect(array_column($pages, 'page'))->toBe(['dashboard', 'oauth-connections'])
        ->and($pages[1]['url'])->toBe(OAuthPlugin::get()->getOAuthConnectionsUrl());
});

test('the page gets the authenticated layout once logged in', function () {
    $fortress = Guardian::getDefaultFortress()->authenticatedLayout('layouts.app');

    expect($fortress->usesAuthenticatedLayout('oauth-connections'))->toBeTrue()
        ->and($fortress->getLayoutForPage('oauth-connections'))->toBe('layouts.app')
        ->and($fortress->getLayoutForPage('oauth-connections', isAuthenticated: false))->not->toBe('layouts.app');
});
