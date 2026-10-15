<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\Concerns;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Tests\TestCase;
use InvalidArgumentException;

class HasOAuthNormalizeProvidersTest extends TestCase
{
    public function test_it_rejects_a_blank_provider_value(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('index [1]');

        Fortress::make()->plugin(OAuthPlugin::make(providers: ['github', '']));
    }

    public function test_it_rejects_a_non_string_provider_value(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid value at index [0]');

        Fortress::make()->plugin(OAuthPlugin::make(providers: [123]));
    }
}
