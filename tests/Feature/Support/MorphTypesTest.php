<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\Support;

use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Testing\Fixtures\User;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthIdentities;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;

// An application that adds a morph map after Guardian kept rows under the class name.

afterEach(function () {
    Relation::morphMap([], merge: false);
});

function aliasTheUser(): void
{
    Relation::morphMap(['user' => User::class]);
}

test('new rows keep the morph alias', function () {
    aliasTheUser();
    $user = $this->createUser();

    app(OAuthIdentities::class)->link(Guardian::getCurrentOrDefaultFortress(), $user, 'github', 'gh-1');

    expect(DB::table('guardian_oauth_identities')->value('authenticatable_type'))->toBe('user');
});

test('rows kept under the class name still count', function () {
    $user = $this->createUser();
    $fortress = Guardian::getCurrentOrDefaultFortress();
    app(OAuthIdentities::class)->link($fortress, $user, 'github', 'gh-1');

    aliasTheUser();

    expect((string) app(OAuthIdentities::class)->findAuthenticatableId($fortress, 'github', 'gh-1', User::class))->toBe((string) $user->getKey());
});

test('linking again moves an identity to the morph alias', function () {
    $user = $this->createUser();
    $fortress = Guardian::getCurrentOrDefaultFortress();
    app(OAuthIdentities::class)->link($fortress, $user, 'github', 'gh-1');

    aliasTheUser();
    app(OAuthIdentities::class)->link($fortress, $user, 'github', 'gh-1', 'new@github.test');

    expect(DB::table('guardian_oauth_identities')->count())->toBe(1);
    expect(DB::table('guardian_oauth_identities')->value('authenticatable_type'))->toBe('user');
    expect(DB::table('guardian_oauth_identities')->value('email'))->toBe('new@github.test');
});

test('an identity of a deleted user under the alias is released', function () {
    aliasTheUser();
    $gone = $this->createUser();
    app(OAuthIdentities::class)->link(Guardian::getCurrentOrDefaultFortress(), $gone, 'github', 'gh-1');
    $gone->delete();

    $user = $this->createUser();
    app(OAuthIdentities::class)->link(Guardian::getCurrentOrDefaultFortress(), $user, 'github', 'gh-1');

    expect((string) DB::table('guardian_oauth_identities')->value('authenticatable_id'))->toBe((string) $user->getKey());
});
