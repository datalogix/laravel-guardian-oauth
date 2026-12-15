<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianOAuth\Exceptions\OAuthException;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthIdentities;
use Datalogix\GuardianOAuth\Support\OAuth\PendingOAuthLink;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Exceptions;
use Mockery;
use PDOException;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->plugin(OAuthPlugin::make(providers: ['github']))]);
});

test('a link kept for another user links nothing', function () {
    $user = $this->createUser();

    app(PendingOAuthLink::class)->complete(Guardian::getDefaultFortress(), $user, [
        'user_id' => $user->getKey() + 1,
        'provider' => 'github',
        'provider_user_id' => 'gh-1',
    ]);

    expect(app(OAuthIdentities::class)->linkedTo(Guardian::getDefaultFortress(), $user))->toBe([]);
});

test('an identity linked meanwhile to another account fails the login', function () {
    Exceptions::fake();
    $user = $this->createUser();

    $identities = Mockery::mock(OAuthIdentities::class);
    $identities->shouldReceive('link')->once()->andThrow(
        new QueryException('sqlite', 'insert into "guardian_oauth_identities" ...', [], new PDOException('UNIQUE constraint failed'))
    );
    $this->app->instance(OAuthIdentities::class, $identities);

    try {
        app(PendingOAuthLink::class)->complete(Guardian::getDefaultFortress(), $user, [
            'user_id' => $user->getKey(),
            'provider' => 'github',
            'provider_user_id' => 'gh-1',
        ]);
        $this->fail('The link was not refused.');
    } catch (OAuthException $exception) {
        expect($exception->getMessage())->toBe(OAuthException::identityAlreadyLinked()->getMessage());
    }

    Exceptions::assertReported(QueryException::class);
});
