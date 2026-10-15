<?php

namespace Datalogix\GuardianOAuth\Tests\Feature;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Tests\TestCase;
use InvalidArgumentException;

class FortressTest extends TestCase
{
    public function test_oauth_provider_names_cannot_exceed_the_column_length(): void
    {
        $provider = str_repeat('a', OAuthPlugin::MAX_PROVIDER_LENGTH + 1);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("OAuth provider [{$provider}] is longer than");

        Fortress::make()->plugin(OAuthPlugin::make(providers: [$provider]));
    }

    public function test_oauth_provider_names_up_to_the_column_length_are_accepted(): void
    {
        $provider = str_repeat('a', OAuthPlugin::MAX_PROVIDER_LENGTH);

        $this->assertSame([$provider], OAuthPlugin::for(Fortress::make()->plugin(OAuthPlugin::make(providers: [$provider])))->getOAuthProviders());
    }
}
