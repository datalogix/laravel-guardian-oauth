<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\Framework;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Framework\Livewire\LivewireAdapter;
use Datalogix\Guardian\Framework\Livewire\Pages\Login;
use Datalogix\GuardianOAuth\Framework\Livewire\Pages\OAuthCompleteRegistration;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

class FrameworkAdaptersTest extends TestCase
{
    #[Group('livewire')]
    public function test_the_livewire_adapter_registers_every_bundled_page_component(): void
    {
        $fortress = Fortress::make()->livewire()->basic('pages')->plugin(OAuthPlugin::make(providers: ['github']));

        $components = (new LivewireAdapter)->components($fortress);

        $this->assertContains(Login::class, $components);
        $this->assertContains(OAuthCompleteRegistration::class, $components);
        $this->assertSame([], $fortress->pullPersistentMiddleware());
    }
}
