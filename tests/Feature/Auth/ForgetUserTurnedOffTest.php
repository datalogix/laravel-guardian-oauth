<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\Auth;

use Datalogix\Guardian\Guardian;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthIdentities;
use Illuminate\Support\Facades\DB;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function ($app) {
    $app['config']->set('guardian.forget_deleted_users', false);
});

test('the config turns forgetting deleted users off', function () {
    $user = $this->createUser();
    app(OAuthIdentities::class)->link(Guardian::getCurrentOrDefaultFortress(), $user, 'github', 'gh-'.$user->getKey());

    $user->delete();

    expect(DB::table('guardian_oauth_identities')->where('authenticatable_id', (string) $user->getKey())->count())->toBe(1);
});
