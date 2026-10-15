<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

#[Group('socialite')]
class OAuthConnectionsSignedInPageTest extends TestCase
{
    protected function fortresses(): array
    {
        return [Fortress::make()->basic()->passwordUpdate()->plugin(OAuthPlugin::make(providers: ['github'], connections: true))];
    }

    public function test_the_page_is_listed_among_the_core_ones(): void
    {
        $pages = Guardian::getSignedInPages();

        $this->assertSame(['update-password', 'oauth-connections'], array_column($pages, 'page'));
        $this->assertSame(OAuthPlugin::get()->oauthConnectionsUrl(), $pages[1]['url']);
    }

    public function test_the_page_gets_the_signed_in_layout_once_signed_in(): void
    {
        $fortress = Guardian::getDefaultFortress()->signedInLayout('layouts.app');

        $this->assertTrue($fortress->usesSignedInLayout('oauth-connections'));
        $this->assertSame('layouts.app', $fortress->getLayoutForPage('oauth-connections'));
        $this->assertNotSame('layouts.app', $fortress->getLayoutForPage('oauth-connections', signedIn: false));
    }
}
