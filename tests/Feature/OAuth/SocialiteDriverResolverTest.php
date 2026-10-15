<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\SocialiteDriverResolver;
use Datalogix\GuardianOAuth\Tests\TestCase;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use PHPUnit\Framework\Attributes\Group;

#[Group('socialite')]
class SocialiteDriverResolverTest extends TestCase
{
    protected function fortresses(): array
    {
        return [Fortress::make()->basic()->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github']))];
    }

    public function test_it_sets_the_callback_url_on_the_driver(): void
    {
        $driver = \Mockery::mock(AbstractProvider::class);
        $driver->shouldReceive('redirectUrl')->once()->with('https://app.test/callback')->andReturnSelf();
        $driver->shouldReceive('enablePKCE')->andReturnSelf();
        Socialite::shouldReceive('driver')->with('github')->andReturn($driver);

        $resolved = (new SocialiteDriverResolver)->resolve('github', 'https://app.test/callback');

        $this->assertSame($driver, $resolved);
    }

    public function test_it_enables_pkce_on_the_driver(): void
    {
        $driver = \Mockery::mock(AbstractProvider::class);
        $driver->shouldReceive('redirectUrl')->andReturnSelf();
        $driver->shouldReceive('enablePKCE')->once()->andReturnSelf();
        $driver->shouldNotReceive('stateless');
        Socialite::shouldReceive('driver')->with('github')->andReturn($driver);

        $resolved = (new SocialiteDriverResolver)->resolve('github', 'https://app.test/callback');

        $this->assertSame($driver, $resolved);
    }
}
