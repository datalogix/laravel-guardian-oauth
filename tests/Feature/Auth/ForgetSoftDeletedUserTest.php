<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\Auth;

use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Testing\Fixtures\SoftDeletingUser;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthIdentities;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function ($app) {
    $app['config']->set('auth.providers.users.model', SoftDeletingUser::class);
});

beforeEach(function () {
    Schema::table('users', fn (Blueprint $table) => $table->softDeletes());
});

function userWithEverythingKept(): SoftDeletingUser
{
    $user = SoftDeletingUser::create(['name' => 'Jane', 'email' => 'jane@example.com', 'password' => Hash::make('secret')]);

    app(OAuthIdentities::class)->link(Guardian::getCurrentOrDefaultFortress(), $user, 'github', 'gh-1', accessToken: 'access', refreshToken: 'refresh');

    return $user;
}

function rowsIn(string $table): int
{
    return DB::table($table)->count();
}

test('a soft deleted user loses its provider tokens and old passwords only', function () {
    $user = userWithEverythingKept();

    $user->delete();

    expect(rowsIn('guardian_oauth_identities'))->toBe(1);
    expect(DB::table('guardian_oauth_identities')->value('access_token'))->toBeNull();
    expect(DB::table('guardian_oauth_identities')->value('refresh_token'))->toBeNull();
});

test('a force deleted user is forgotten', function () {
    $user = userWithEverythingKept();

    $user->forceDelete();

    expect(rowsIn('guardian_oauth_identities'))->toBe(0);
});

test('a deletion rolled back forgets nothing', function () {
    $user = userWithEverythingKept();

    DB::beginTransaction();
    $user->forceDelete();
    DB::rollBack();

    expect(rowsIn('guardian_oauth_identities'))->toBe(1);
});
