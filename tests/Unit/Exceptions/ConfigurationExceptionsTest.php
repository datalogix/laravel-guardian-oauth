<?php

namespace Datalogix\GuardianOAuth\Tests\Unit\Exceptions;

use Datalogix\Guardian\Exceptions\GuardianException;
use Datalogix\GuardianOAuth\Exceptions\OAuthConfigurationException;
use Datalogix\GuardianOAuth\Exceptions\OAuthProviderNotConfiguredException;
use PHPUnit\Framework\TestCase;

class ConfigurationExceptionsTest extends TestCase
{
    public function test_oauth_configuration_exception_socialite_not_installed(): void
    {
        $exception = OAuthConfigurationException::socialiteNotInstalled('default');

        $this->assertInstanceOf(GuardianException::class, $exception);
        $this->assertStringContainsString('[default]', $exception->getMessage());
        $this->assertStringContainsString('composer require laravel/socialite', $exception->getMessage());
    }

    public function test_oauth_provider_not_configured_exception(): void
    {
        $exception = OAuthProviderNotConfiguredException::make('default', 'github');

        $this->assertStringContainsString('[default]', $exception->getMessage());
        $this->assertStringContainsString('[github]', $exception->getMessage());
    }
}
