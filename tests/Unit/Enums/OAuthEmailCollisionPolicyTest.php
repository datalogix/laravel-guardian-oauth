<?php

namespace Datalogix\GuardianOAuth\Tests\Unit\Enums;

use Datalogix\GuardianOAuth\Enums\OAuthEmailCollisionPolicy;

test('the stored values of the cases', function () {
    expect(array_map(fn (OAuthEmailCollisionPolicy $case) => $case->value, OAuthEmailCollisionPolicy::cases()))->toBe([
        'link_existing', 'deny_with_error', 'require_manual_link',
    ]);
});
