<?php

namespace Datalogix\GuardianOAuth\Tests\Feature;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Support\EventTypes;
use Datalogix\GuardianOAuth\Enums\OAuthAccountEvent;
use Datalogix\GuardianOAuth\Tests\TestCase;

class EventTypesTest extends TestCase
{
    protected function fortresses(): array
    {
        return [Fortress::make()->basic()];
    }

    public function test_the_core_types_are_registered(): void
    {
        $this->assertSame(OAuthAccountEvent::OAuthLinked, app(EventTypes::class)->accountEventFrom('oauth_linked'));
    }
}
