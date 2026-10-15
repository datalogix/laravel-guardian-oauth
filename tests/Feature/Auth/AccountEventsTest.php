<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\Auth;

use Datalogix\Guardian\Events\AccountEventRecorded;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianOAuth\Enums\OAuthAccountEvent;
use Datalogix\GuardianOAuth\Tests\TestCase;
use Illuminate\Support\Facades\Event;

class AccountEventsTest extends TestCase
{
    protected function fortresses(): array
    {
        return [Fortress::make()->basic()->passwordUpdate()];
    }

    public function test_a_linked_provider_is_told_with_the_provider(): void
    {
        Event::fake([AccountEventRecorded::class]);
        $user = $this->createUser();
        $fortress = Guardian::getCurrentOrDefaultFortress();

        $fortress->recordAccountEvent($user, OAuthAccountEvent::OAuthLinked, ['provider' => 'GitHub']);

        Event::assertDispatchedTimes(AccountEventRecorded::class, 1);
        Event::assertDispatched(AccountEventRecorded::class, fn (AccountEventRecorded $event) => $event->fortress === $fortress
            && $event->user->is($user)
            && $event->event === OAuthAccountEvent::OAuthLinked
            && $event->details === ['provider' => 'GitHub']);
    }

    public function test_the_events_are_described_with_the_provider(): void
    {
        $this->assertStringContainsString('(GitHub)', OAuthAccountEvent::OAuthLinked->describe(['provider' => 'GitHub']));
        $this->assertStringContainsString('(GitHub)', OAuthAccountEvent::OAuthUnlinked->describe(['provider' => 'GitHub']));
        $this->assertFalse(OAuthAccountEvent::OAuthLinked->isFailure());
        $this->assertTrue(OAuthAccountEvent::OAuthUnlinked->isKeptByDefault());
    }
}
