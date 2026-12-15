<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\Notifications;

use Datalogix\Guardian\Events\AccountEventRecorded;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianOAuth\Enums\OAuthAccountEvent;
use Illuminate\Support\Facades\Event;

it('is dispatched with the provider even for a user without an e-mail', function () {
    Event::fake([AccountEventRecorded::class]);
    $fortress = Guardian::getCurrentOrDefaultFortress();
    $user = $this->createUser(['email' => '']);

    $fortress->recordAccountEvent($user, OAuthAccountEvent::OAuthLinked, ['provider' => 'Github']);

    Event::assertDispatched(AccountEventRecorded::class, fn (AccountEventRecorded $event) => $event->fortress === $fortress
        && $event->user->is($user)
        && $event->type === OAuthAccountEvent::OAuthLinked
        && $event->details['provider'] === 'Github'
        && $event->mailTo === null);
});

test('every security event names the provider and is undone by resetting the password', function () {
    foreach (OAuthAccountEvent::cases() as $event) {
        $this->assertNotEmpty($event->label(), $event->value);
        $this->assertStringContainsString('GitHub', $event->lines(['provider' => 'GitHub'])[0], $event->value);
        $this->assertTrue($event->isSecurityEvent(), $event->value);
        $this->assertTrue($event->isNotifiedByDefault(), $event->value);
        $this->assertFalse($event->isCausedByApplication(), $event->value);
        $this->assertTrue($event->isRecoverableByPasswordReset(), $event->value);
        $this->assertNull($event->action([], Guardian::getCurrentOrDefaultFortress()), $event->value);
    }
});
