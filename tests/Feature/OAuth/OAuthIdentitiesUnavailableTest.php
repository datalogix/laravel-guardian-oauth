<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Guardian;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthIdentities;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    // An app that never enabled OAuth: the migration never ran.
    Schema::dropIfExists('guardian_oauth_identities');

    $this->identities = app(OAuthIdentities::class);
    $this->fortress = Guardian::getCurrentOrDefaultFortress();
});

it('is not available without the table', function () {
    expect($this->identities->isAvailable())->toBeFalse();
});

it('finds no authenticatable id', function () {
    expect($this->identities->findAuthenticatableId($this->fortress, 'github', 'gh-1', 'App\\Models\\User'))->toBeNull();
});

it('links nothing', function () {
    $this->identities->link($this->fortress, $this->createUser(), 'github', 'gh-1');

    expect(Schema::hasTable('guardian_oauth_identities'))->toBeFalse();
});

it('finds no identity', function () {
    expect($this->identities->find($this->fortress, $this->createUser(), 'github'))->toBeNull();
});

it('lists no linked identity', function () {
    expect($this->identities->linkedTo($this->fortress, $this->createUser()))->toBe([]);
});

it('unlinks nothing', function () {
    expect($this->identities->unlink($this->fortress, $this->createUser(), 'github'))->toBeFalse();
});

it('updates no token', function () {
    $this->identities->updateTokens($this->fortress, $this->createUser(), 'github', 'access', 'refresh', now()->addHour());

    expect(Schema::hasTable('guardian_oauth_identities'))->toBeFalse();
});

it('forgets no token', function () {
    expect($this->identities->forgetTokens($this->createUser()))->toBe(0);
});
