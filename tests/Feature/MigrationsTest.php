<?php

namespace Datalogix\GuardianOAuth\Tests\Feature;

use Datalogix\Guardian\Exceptions\TableConfigurationException;
use Illuminate\Support\Facades\Schema;

function migrateOAuth(string $direction): void
{
    $paths = test()->packageMigrationPaths();

    foreach ($direction === 'down' ? array_reverse($paths) : $paths as $path) {
        (require $path)->{$direction}();
    }
}

function assertOAuthMigrated(bool $migrated): void
{
    expect(Schema::hasTable('guardian_oauth_identities'))->toBe($migrated);
}

test('rolling back removes what they added and nothing else', function () {
    assertOAuthMigrated(true);

    migrateOAuth('down');

    assertOAuthMigrated(false);
    expect(Schema::hasColumns('users', ['id', 'name', 'email', 'password']))->toBeTrue();
});

test('they run again after a rollback', function () {
    migrateOAuth('down');
    migrateOAuth('up');

    assertOAuthMigrated(true);
});

test('running them twice changes nothing', function () {
    migrateOAuth('up');

    assertOAuthMigrated(true);
});

test('a table of the application with the same name is not taken over', function (string $table, int $migration) {
    Schema::drop($table);
    Schema::create($table, fn ($blueprint) => $blueprint->id());

    $this->expectException(TableConfigurationException::class);
    $this->expectExceptionMessage("[{$table}] table already exists but is missing the columns");

    (require $this->packageMigrationPaths()[$migration])->up();
})->with([
    'oauth identities' => ['guardian_oauth_identities', 0],
]);

test('the user keys are kept as strings for uuids and ulids', function () {
    expect(Schema::getColumnType('guardian_oauth_identities', 'authenticatable_id'))->toBeIn(['varchar', 'string', 'text']);
});
