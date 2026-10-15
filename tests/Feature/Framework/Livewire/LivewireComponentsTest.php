<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\Framework\Livewire;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Framework\Livewire\LivewireAdapter;
use Datalogix\Guardian\Framework\Livewire\Pages\Login;
use Datalogix\GuardianOAuth\Framework\Livewire\Pages\OAuthCompleteRegistration;
use Datalogix\GuardianOAuth\Http\Controllers\OAuthController;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

#[Group('livewire')]
class LivewireComponentsTest extends TestCase
{
    public function test_components_are_discovered_from_the_enabled_features(): void
    {
        $fortress = Fortress::make()->livewire()->basic('pages')->plugin(OAuthPlugin::make(providers: ['github']));

        $components = (new LivewireAdapter)->components($fortress);

        $this->assertContains(Login::class, $components);
        $this->assertContains(OAuthCompleteRegistration::class, $components);
    }

    public function test_route_actions_that_are_not_livewire_components_are_ignored(): void
    {
        $fortress = Fortress::make()->livewire()->id('mixed')
            ->login(routeAction: fn () => 'a closure')
            ->signUp(routeAction: OAuthController::class)
            ->passwordReset(
                forgotPasswordRouteAction: [OAuthController::class, 'redirect'],
                resetPasswordRouteAction: false,
            )
            ->logout();

        $this->assertSame([], (new LivewireAdapter)->components($fortress));
    }
}
