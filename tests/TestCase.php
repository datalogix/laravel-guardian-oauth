<?php

namespace Datalogix\GuardianOAuth\Tests;

use Datalogix\Guardian\Testing\TestCase as GuardianTestCase;
use Datalogix\GuardianOAuth\OAuthServiceProvider;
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
        $app['config']->set('services.github', [
            'client_id' => 'test-github-client-id',
            'client_secret' => 'test-github-client-secret',
            'redirect' => 'http://localhost/oauth/github/callback',
        ]);

        parent::getEnvironmentSetUp($app);
    }

    protected function fixtureViewPaths(): array
    {
        return [__DIR__.'/Fixtures/views/guardian'];
    }

    protected function packageMigrationPaths(): array
    {
        return [...$this->migrationsIn(dirname(__DIR__).'/database/migrations'), ...parent::packageMigrationPaths()];
    }
}
