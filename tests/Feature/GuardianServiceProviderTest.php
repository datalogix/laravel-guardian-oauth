<?php

namespace Datalogix\GuardianOAuth\Tests\Feature;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Tests\TestCase;
use Datalogix\GuardianPluginKit\Testing\Attributes\WithFortresses;

class GuardianServiceProviderTest extends TestCase
{
    protected function withOAuth(): array
    {
        return [Fortress::make()->basic()->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github']))];
    }

    #[WithFortresses('withOAuth')]
    public function test_oauth_migration_is_loaded(): void
    {
        $paths = implode('|', $this->app->make('migrator')->paths());

        $this->assertStringContainsString('create_oauth_identities_table', $paths);
    }

    public function test_oauth_migration_is_not_loaded_without_the_plugin(): void
    {
        $paths = implode('|', $this->app->make('migrator')->paths());

        $this->assertStringNotContainsString('create_oauth_identities_table', $paths);
    }
}
