<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\Notifications;

use Datalogix\Guardian\Events\AccountEventRecorded;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianOAuth\Enums\OAuthAccountEvent;
use Datalogix\GuardianOAuth\Tests\TestCase;
use Illuminate\Support\Facades\Event;

class SecurityEventsTest extends TestCase
{
    protected function fortresses(): array
    {
        return [Fortress::make()->basic()];
    }

    public function test_it_is_dispatched_with_the_provider_even_for_a_user_without_an_email(): void
    {
        Event::fake([AccountEventRecorded::class]);
        $fortress = Guardian::getCurrentOrDefaultFortress();
        $user = $this->createUser(['email' => '']);

        $fortress->recordAccountEvent($user, OAuthAccountEvent::OAuthLinked, ['provider' => 'Github']);

        Event::assertDispatched(AccountEventRecorded::class, fn (AccountEventRecorded $event) => $event->fortress === $fortress
            && $event->user->is($user)
            && $event->event === OAuthAccountEvent::OAuthLinked
            && $event->details['provider'] === 'Github'
            && $event->mailTo === null);
    }

    public function test_every_security_event_names_the_provider_and_is_undone_by_resetting_the_password(): void
    {
        foreach (OAuthAccountEvent::cases() as $event) {
            $this->assertNotEmpty($event->label(), $event->value);
            $this->assertStringContainsString('GitHub', $event->lines(['provider' => 'GitHub'])[0], $event->value);
            $this->assertTrue($event->isSecurityEvent(), $event->value);
            $this->assertTrue($event->isSentByDefault(), $event->value);
            $this->assertFalse($event->isCausedByTheApplication(), $event->value);
            $this->assertTrue($event->isUndoneByResettingThePassword(), $event->value);
            $this->assertNull($event->action([], Guardian::getCurrentOrDefaultFortress()), $event->value);
        }
    }
}
