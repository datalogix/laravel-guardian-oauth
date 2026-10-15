<?php

namespace Datalogix\GuardianOAuth\Tests\Feature;

use Closure;
use Datalogix\Guardian\Exceptions\EmailVerificationConfigurationException;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\FortressRegistry;
use Datalogix\GuardianOAuth\Exceptions\OAuthConfigurationException;
use Datalogix\GuardianOAuth\Exceptions\OAuthProviderNotConfiguredException;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class FortressRegistryTest extends TestCase
{
    public function test_validate_throws_when_oauth_is_enabled_without_socialite_installed(): void
    {
        $plugin = new class(providers: ['github']) extends OAuthPlugin
        {
            protected function socialiteIsInstalled(): bool
            {
                return false;
            }
        };
        $registry = new FortressRegistry;
        $registry->register(Fortress::make()->id('default')->default()->plugin($plugin));

        $this->expectException(OAuthConfigurationException::class);
        $this->expectExceptionMessage(OAuthConfigurationException::socialiteNotInstalled('default')->getMessage());

        $registry->validate();
    }

    public function test_validate_does_not_require_socialite_when_oauth_is_disabled(): void
    {
        $this->expectNotToPerformAssertions();

        $plugin = new class(routeAction: false) extends OAuthPlugin
        {
            protected function socialiteIsInstalled(): bool
            {
                return false;
            }
        };
        $registry = new FortressRegistry;
        $registry->register(Fortress::make()->id('default')->default()->plugin($plugin));

        $registry->validate();
    }

    public function test_validate_throws_when_an_oauth_provider_has_no_credentials(): void
    {
        $registry = new FortressRegistry;
        $registry->register(
            Fortress::make()->id('default')->default()->plugin(OAuthPlugin::make(providers: ['unconfigured-provider']))
        );

        $this->expectException(OAuthProviderNotConfiguredException::class);
        $this->expectExceptionMessage(OAuthProviderNotConfiguredException::make('default', 'unconfigured-provider')->getMessage());

        $registry->validate();
    }

    public function test_validate_passes_when_the_oauth_provider_is_configured(): void
    {
        $this->expectNotToPerformAssertions();

        $registry = new FortressRegistry;
        $registry->register(
            Fortress::make()->id('default')->default()->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github']))
        );

        $registry->validate();
    }

    public static function fortressesThatLaravelCannotSendTheVerificationEmailFor(): array
    {
        return [
            'social login creating users' => [fn () => Fortress::make()->id('default')->default()->plugin(OAuthPlugin::make(providers: ['github'], createUserIfMissing: true))],
        ];
    }

    #[DataProvider('fortressesThatLaravelCannotSendTheVerificationEmailFor')]
    public function test_validate_throws_when_new_users_must_verify_their_email_without_a_verify_route(Closure $fortress): void
    {
        $registry = new FortressRegistry;
        $registry->register($fortress());

        $this->expectException(EmailVerificationConfigurationException::class);
        $this->expectExceptionMessage('MustVerifyEmail');

        $registry->validate();
    }

    public static function fortressesLaravelCanSendTheVerificationEmailFor(): array
    {
        return [
            'social login that creates no users' => [fn () => Fortress::make()->id('default')->default()->plugin(OAuthPlugin::make(providers: ['github'], createUserIfMissing: false))],
        ];
    }

    #[DataProvider('fortressesLaravelCanSendTheVerificationEmailFor')]
    public function test_validate_passes_when_new_users_can_verify_their_email(Closure $fortress): void
    {
        $this->expectNotToPerformAssertions();

        $registry = new FortressRegistry;
        $registry->register($fortress());

        $registry->validate();
    }
}
