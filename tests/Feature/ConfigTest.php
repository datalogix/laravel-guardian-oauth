<?php

namespace Datalogix\GuardianOAuth\Tests\Feature;

use Datalogix\Guardian\Guardian;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthIdentities;
use Datalogix\GuardianOAuth\Tests\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ConfigTest extends TestCase
{
    public function test_the_tables_can_be_renamed(): void
    {
        // An application has one set of tables, and index names are database-wide.
        Schema::drop('oauth_identities');

        config(['guardian-oauth.table' => 'guardian_oauth_identities']);

        [$oauthIdentities] = $this->packageMigrationPaths();
        (require $oauthIdentities)->up();

        $this->assertTrue(Schema::hasTable('guardian_oauth_identities'));

        app(OAuthIdentities::class)->link(Guardian::getCurrentOrDefaultFortress(), $this->createUser(), 'github', '123');

        $this->assertDatabaseHas('guardian_oauth_identities', ['provider' => 'github', 'provider_user_id' => '123']);

        (require $oauthIdentities)->down();

        $this->assertFalse(Schema::hasTable('guardian_oauth_identities'));
    }

    public function test_guardians_tables_can_live_on_another_connection(): void
    {
        config([
            'database.connections.guardian' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'guardian.database_connection' => 'guardian',
        ]);

        [$oauthIdentities] = $this->packageMigrationPaths();
        (require $oauthIdentities)->up();

        $this->assertTrue(Schema::connection('guardian')->hasTable('oauth_identities'));

        app(OAuthIdentities::class)->link(Guardian::getCurrentOrDefaultFortress(), $this->createUser(), 'github', '123');

        $this->assertSame(1, DB::connection('guardian')->table('oauth_identities')->where('provider_user_id', '123')->count());
        $this->assertDatabaseCount('oauth_identities', 0);

        (require $oauthIdentities)->down();

        $this->assertFalse(Schema::connection('guardian')->hasTable('oauth_identities'));
        $this->assertTrue(Schema::hasTable('oauth_identities'));
    }
}
