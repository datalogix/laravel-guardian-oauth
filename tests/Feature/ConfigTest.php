<?php

namespace Datalogix\GuardianOAuth\Tests\Feature;

use Datalogix\Guardian\Guardian;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthIdentities;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

test('the tables can be renamed', function () {
    // An application has one set of tables, and index names are database-wide.
    Schema::drop('guardian_oauth_identities');

    config(['guardian-oauth.tables.identities' => 'custom_oauth_identities']);

    [$oauthIdentities] = $this->packageMigrationPaths();
    (require $oauthIdentities)->up();

    expect(Schema::hasTable('custom_oauth_identities'))->toBeTrue();

    app(OAuthIdentities::class)->link(Guardian::getCurrentOrDefaultFortress(), $this->createUser(), 'github', '123');

    $this->assertDatabaseHas('custom_oauth_identities', ['provider' => 'github', 'provider_user_id' => '123']);

    (require $oauthIdentities)->down();

    expect(Schema::hasTable('custom_oauth_identities'))->toBeFalse();
});

test("guardian's tables can live on another connection", function () {
    config([
        'database.connections.guardian' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
        'guardian.database_connection' => 'guardian',
    ]);

    [$oauthIdentities] = $this->packageMigrationPaths();
    (require $oauthIdentities)->up();

    expect(Schema::connection('guardian')->hasTable('guardian_oauth_identities'))->toBeTrue();

    app(OAuthIdentities::class)->link(Guardian::getCurrentOrDefaultFortress(), $this->createUser(), 'github', '123');

    expect(DB::connection('guardian')->table('guardian_oauth_identities')->where('provider_user_id', '123')->count())->toBe(1);
    $this->assertDatabaseCount('guardian_oauth_identities', 0);

    (require $oauthIdentities)->down();

    expect(Schema::connection('guardian')->hasTable('guardian_oauth_identities'))->toBeFalse();
    expect(Schema::hasTable('guardian_oauth_identities'))->toBeTrue();
});
