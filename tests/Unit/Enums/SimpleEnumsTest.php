<?php

namespace Datalogix\GuardianOAuth\Tests\Unit\Enums;

use Datalogix\GuardianOAuth\Enums\OAuthEmailCollisionPolicy;
use PHPUnit\Framework\TestCase;

class SimpleEnumsTest extends TestCase
{
    public function test_oauth_email_collision_policy_cases(): void
    {
        $this->assertSame([
            'link_existing', 'deny_with_error', 'require_manual_link',
        ], array_map(fn (OAuthEmailCollisionPolicy $case) => $case->value, OAuthEmailCollisionPolicy::cases()));
    }
}
