<?php

namespace Datalogix\GuardianOAuth\Tests;

use Datalogix\GuardianOAuth\OAuthServiceProvider;
use Datalogix\GuardianPluginKit\Testing\TestCase as GuardianTestCase;
use Laravel\Socialite\SocialiteServiceProvider;

/**
 * Guardian's own test case, with the plugin and Socialite installed.
 */
abstract class TestCase extends GuardianTestCase
{
    protected function getPackageProviders($app): array
    {
        return [...parent::getPackageProviders($app), SocialiteServiceProvider::class, OAuthServiceProvider::class];
    }

    protected function getEnvironmentSetUp($app): void
    {
        if ($this->usesFixtureViews()) {
            $app['view']->prependNamespace('guardian', __DIR__.'/Fixtures/views/guardian');
        }

        $app['config']->set('services.github', [
            'client_id' => 'test-github-client-id',
            'client_secret' => 'test-github-client-secret',
            'redirect' => 'http://localhost/oauth/github/callback',
        ]);

        parent::getEnvironmentSetUp($app);
    }

    protected function packageMigrationPaths(): array
    {
        return [
            dirname(__DIR__).'/database/migrations/2026_01_01_000002_create_oauth_identities_table.php',
            ...parent::packageMigrationPaths(),
        ];
    }
}
