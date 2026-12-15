<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\Auth;

use Datalogix\Guardian\Guardian;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthIdentities;
use Illuminate\Support\Facades\DB;

const FORGOTTEN_TABLES = ['guardian_oauth_identities'];

function keptAbout($user): void
{
    app(OAuthIdentities::class)->link(Guardian::getCurrentOrDefaultFortress(), $user, 'github', 'gh-'.$user->getKey());
}

function rowsOf($user): array
{
    return collect(FORGOTTEN_TABLES)
        ->mapWithKeys(fn ($table) => [$table => DB::table($table)->where('authenticatable_id', (string) $user->getKey())->count()])
        ->all();
}

test('forget user deletes what guardian keeps about the user only', function () {
    $user = $this->createUser();
    $other = $this->createUser();
    keptAbout($user);
    keptAbout($other);

    Guardian::forgetUser($user);

    expect(rowsOf($user))->toBe(array_fill_keys(FORGOTTEN_TABLES, 0));
    expect(rowsOf($other))->toBe(array_fill_keys(FORGOTTEN_TABLES, 1));
});

test('deleting the user forgets it', function () {
    $user = $this->createUser();
    keptAbout($user);

    $user->delete();

    expect(rowsOf($user))->toBe(array_fill_keys(FORGOTTEN_TABLES, 0));
});
