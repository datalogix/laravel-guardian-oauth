<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\Concerns;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Framework\Livewire\Layout;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Tests\TestCase;

class HasLayoutsPerFeatureTest extends TestCase
{
    public function test_oauth_layout_is_the_one_of_the_page_completing_the_registration(): void
    {
        $fortress = Fortress::make()->basic()->plugin(OAuthPlugin::make(providers: ['github'], completeRegistrationLayout: Layout::Split));

        $this->assertSame(Layout::Split->value, $fortress->getLayoutForPage('oauth-complete-registration'));
    }
}
