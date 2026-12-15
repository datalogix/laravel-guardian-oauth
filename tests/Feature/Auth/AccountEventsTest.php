<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\Auth;

use Datalogix\Guardian\Events\AccountEventRecorded;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianOAuth\Enums\OAuthAccountEvent;
use Illuminate\Support\Facades\Event;

test('a linked provider is told with the provider', function () {
    Event::fake([AccountEventRecorded::class]);
    $user = $this->createUser();
    $fortress = Guardian::getCurrentOrDefaultFortress();

    $fortress->recordAccountEvent($user, OAuthAccountEvent::OAuthLinked, ['provider' => 'GitHub']);

    Event::assertDispatchedTimes(AccountEventRecorded::class, 1);
    Event::assertDispatched(AccountEventRecorded::class, fn (AccountEventRecorded $event) => $event->fortress === $fortress
        && $event->user->is($user)
        && $event->type === OAuthAccountEvent::OAuthLinked
        && $event->details === ['provider' => 'GitHub']);
});

test('the events are described with the provider', function () {
    expect(OAuthAccountEvent::OAuthLinked->describe(['provider' => 'GitHub']))->toContain('(GitHub)');
    expect(OAuthAccountEvent::OAuthUnlinked->describe(['provider' => 'GitHub']))->toContain('(GitHub)');
    expect(OAuthAccountEvent::OAuthLinked->isFailure())->toBeFalse();
    expect(OAuthAccountEvent::OAuthUnlinked->isKeptByDefault())->toBeTrue();
});
