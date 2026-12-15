<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\Concerns;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Framework\Livewire\Layout;
use Datalogix\GuardianOAuth\OAuthPlugin;

test('the oauth layout is the one of the page completing the registration', function () {
    $fortress = Fortress::make()->basic()->plugin(OAuthPlugin::make(providers: ['github'], oauthCompleteRegistrationLayout: Layout::Split));

    expect($fortress->getLayoutForPage('oauth-complete-registration'))->toBe(Layout::Split->value);
});
