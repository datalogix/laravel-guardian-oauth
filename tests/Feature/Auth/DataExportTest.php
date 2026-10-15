<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\Auth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthIdentities;
use Datalogix\GuardianOAuth\Tests\TestCase;
use Datalogix\GuardianPluginKit\Events\CollectingUserData;

class DataExportTest extends TestCase
{
    protected function fortresses(): array
    {
        return [Fortress::make()->basic()->plugin(OAuthPlugin::make(providers: ['github']))->emailVerification(isRequired: false)];
    }

    public function test_it_gives_what_guardian_keeps_and_no_secret(): void
    {
        $user = $this->createUser();
        app(OAuthIdentities::class)->link(Guardian::getCurrentOrDefaultFortress(), $user, 'github', 'gh-1', 'jane@github.test', accessToken: 'secret-token');

        event($collecting = new CollectingUserData(Guardian::getCurrentOrDefaultFortress(), $user));
        $data = $collecting->sections;

        $this->assertSame('jane@github.test', $data['connected_accounts']['github']['email']);
        $this->assertStringNotContainsString('secret-token', json_encode($data));
    }
}
