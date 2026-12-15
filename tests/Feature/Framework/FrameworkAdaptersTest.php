<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\Framework;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Framework\Livewire\LivewireAdapter;
use Datalogix\Guardian\Framework\Livewire\Pages\Login;
use Datalogix\GuardianOAuth\Framework\Livewire\Pages\OAuthCompleteRegistration;
use Datalogix\GuardianOAuth\OAuthPlugin;

test('the livewire adapter registers every bundled page component', function () {
    $fortress = Fortress::make()->livewire()->basic('pages')->plugin(OAuthPlugin::make(providers: ['github']));

    $components = (new LivewireAdapter)->components($fortress);

    expect($components)->toContain(Login::class);
    expect($components)->toContain(OAuthCompleteRegistration::class);
    expect($fortress->getPersistentMiddleware())->toBe([]);
})->group('livewire');
