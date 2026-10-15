<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\Framework\Inertia;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Framework\Inertia\InertiaAdapter;
use PHPUnit\Framework\Attributes\Group;

#[Group('inertia')]
class InertiaRoutesTest extends InertiaTestCase
{
    public function test_page_components_are_named_after_the_prefix_and_the_page(): void
    {
        $default = Fortress::make()->inertia();

        $this->assertSame('Guardian/OAuthCompleteRegistration', InertiaAdapter::component('oauth-complete-registration', $default));
    }
}
