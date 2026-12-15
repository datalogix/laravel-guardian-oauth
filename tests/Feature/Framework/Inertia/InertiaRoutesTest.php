<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\Framework\Inertia;

use Datalogix\Guardian\Enums\Framework;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Framework\FrameworkResolver;

test('the page components are named after the prefix and the page', function () {
    $default = Fortress::make()->inertia();

    expect(app(FrameworkResolver::class)->adapter(Framework::Inertia)->componentFor('oauth-complete-registration', $default))
        ->toBe('Guardian/OAuthCompleteRegistration');
});
