<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\Features;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianOAuth\Features\OAuthCompleteRegistrationFeature;
use Datalogix\GuardianOAuth\Tests\TestCase;

class FeaturePageNamesTest extends TestCase
{
    public function test_oauth_complete_registration_feature_page_name(): void
    {
        $this->assertSame(
            'oauth-complete-registration',
            (new OAuthCompleteRegistrationFeature(Fortress::make()->basic()))->getPageName()
        );
    }
}
