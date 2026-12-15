<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Testing\Fixtures\SoftDeletingUser;
use Datalogix\GuardianOAuth\Exceptions\OAuthException;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthIdentities;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    $this->identities = app(OAuthIdentities::class);
    $this->fortress = Guardian::getCurrentOrDefaultFortress();
});

it('is available when the table exists', function () {
    expect($this->identities->isAvailable())->toBeTrue();
});

it('links and finds the authenticatable id', function () {
    $user = $this->createUser();

    $this->identities->link($this->fortress, $user, 'github', 'gh-1', 'user@example.com', 'Name', null, 'access-token', 'refresh-token');

    $id = $this->identities->findAuthenticatableId($this->fortress, 'github', 'gh-1', $user::class);

    expect((string) $id)->toBe((string) $user->id);
});

it('finds null when not linked', function () {
    expect($this->identities->findAuthenticatableId($this->fortress, 'github', 'unknown', 'App\\Models\\User'))->toBeNull();
});

it('encrypts the tokens on link and decrypts them on find', function () {
    $user = $this->createUser();

    $this->identities->link($this->fortress, $user, 'github', 'gh-2', null, null, null, 'secret-access', 'secret-refresh');

    $stored = DB::table('guardian_oauth_identities')->where('provider_user_id', 'gh-2')->first();
    expect($stored->access_token)->not->toContain('secret-access');

    $identity = $this->identities->find($this->fortress, $user, 'github');
    expect($identity['access_token'])->toBe('secret-access')
        ->and($identity['refresh_token'])->toBe('secret-refresh');
});

it('updates an existing identity for the same provider on link', function () {
    $user = $this->createUser();

    $this->identities->link($this->fortress, $user, 'github', 'gh-3');
    $this->identities->link($this->fortress, $user, 'github', 'gh-3', 'updated@example.com');

    expect($this->identities->find($this->fortress, $user, 'github')['email'])->toBe('updated@example.com');
    $this->assertDatabaseCount('guardian_oauth_identities', 1);
});

it('throws on link when the provider user id changes for the same user', function () {
    $user = $this->createUser();

    $this->identities->link($this->fortress, $user, 'github', 'gh-4');

    expect(fn () => $this->identities->link($this->fortress, $user, 'github', 'a-different-id'))
        ->toThrow(OAuthException::class, OAuthException::identityAlreadyLinked()->getMessage());
});

it('throws on link when the provider identity belongs to another existing user', function () {
    $first = $this->createUser();
    $second = $this->createUser();

    $this->identities->link($this->fortress, $first, 'github', 'gh-5');

    expect(fn () => $this->identities->link($this->fortress, $second, 'github', 'gh-5'))
        ->toThrow(OAuthException::class, OAuthException::identityAlreadyLinked()->getMessage());
});

it('releases on link a stale identity owned by a deleted user', function () {
    $ghost = $this->createUser();
    $this->identities->link($this->fortress, $ghost, 'github', 'gh-6');
    $ghost->delete();

    $newOwner = $this->createUser();

    $this->identities->link($this->fortress, $newOwner, 'github', 'gh-6');

    expect((string) $this->identities->findAuthenticatableId($this->fortress, 'github', 'gh-6', $newOwner::class))
        ->toBe((string) $newOwner->id);
});

it('keeps on link the identity of a soft deleted user who can be restored', function () {
    Schema::table('users', fn (Blueprint $table) => $table->softDeletes());
    $deleted = SoftDeletingUser::query()->findOrFail($this->createUser()->getKey());
    $this->identities->link($this->fortress, $deleted, 'github', 'gh-7');
    $deleted->delete();

    try {
        $this->identities->link($this->fortress, $this->createUser(), 'github', 'gh-7');
        $this->fail('The identity of a soft deleted user was taken.');
    } catch (OAuthException $exception) {
        expect($exception->getMessage())->toBe(OAuthException::identityAlreadyLinked()->getMessage());
    }

    expect((string) $this->identities->findAuthenticatableId($this->fortress, 'github', 'gh-7', SoftDeletingUser::class))
        ->toBe((string) $deleted->getKey());
});

it('releases on link a stale identity whose class no longer exists', function () {
    DB::table('guardian_oauth_identities')->insert([
        'fortress_id' => $this->fortress->getId(),
        'auth_guard' => $this->fortress->getGuard(),
        'authenticatable_type' => 'App\\Models\\NoLongerExists',
        'authenticatable_id' => '999',
        'provider' => 'github',
        'provider_user_id' => 'gh-9',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $newOwner = $this->createUser();

    $this->identities->link($this->fortress, $newOwner, 'github', 'gh-9');

    expect((string) $this->identities->findAuthenticatableId($this->fortress, 'github', 'gh-9', $newOwner::class))
        ->toBe((string) $newOwner->id);
});

it('finds null tokens when they cannot be decrypted', function () {
    $user = $this->createUser();
    $this->identities->link($this->fortress, $user, 'github', 'gh-10', accessToken: 'a-token');

    DB::table('guardian_oauth_identities')
        ->where('provider_user_id', 'gh-10')
        ->update(['access_token' => 'not-encrypted-data']);

    $identity = $this->identities->find($this->fortress, $user, 'github');

    expect($identity['access_token'])->toBeNull();
});
