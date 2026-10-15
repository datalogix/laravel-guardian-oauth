<?php

namespace Datalogix\GuardianOAuth\Tests\Unit\Support;

use Datalogix\GuardianOAuth\Support\OAuth\ProviderName;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ProviderNameTest extends TestCase
{
    public static function providers(): array
    {
        return [
            'github' => ['github', 'GitHub'],
            'gitlab' => ['gitlab', 'GitLab'],
            'linkedin' => ['linkedin-openid', 'LinkedIn'],
            'twitter' => ['twitter', 'X'],
            'google' => ['google', 'Google'],
            'one Guardian does not know' => ['my-provider', 'My Provider'],
        ];
    }

    #[DataProvider('providers')]
    public function test_each_provider_is_named_as_it_writes_itself(string $provider, string $name): void
    {
        $this->assertSame($name, ProviderName::of($provider));
    }
}
