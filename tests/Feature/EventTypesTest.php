<?php

namespace Datalogix\GuardianOAuth\Tests\Feature;

use Datalogix\Guardian\Support\Registries\EventTypes;
use Datalogix\GuardianOAuth\Enums\OAuthAccountEvent;

test('the oauth account events are registered', function () {
    expect(app(EventTypes::class)->accountEventFrom('oauth_linked'))->toBe(OAuthAccountEvent::OAuthLinked);
});
