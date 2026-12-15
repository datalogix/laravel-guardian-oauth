<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Events\AccountEventRecorded;
use Datalogix\Guardian\Fortress;
use Datalogix\GuardianOAuth\Actions\UnlinkOAuthProvider;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Tests\Concerns\ManagesOAuthConnections;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

use function Orchestra\Testbench\Pest\defineEnvironment;

pest()->group('socialite');

uses(ManagesOAuthConnections::class);

defineEnvironment(function ($app) {
    $app['config']->set('services.google', ['client_id' => 'test-google-client-id', 'client_secret' => 'test-google-client-secret']);

    $this->withFortresses(fn (): array => [Fortress::make()->basic()->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github', 'google'], oauthConnections: true))->databaseTransactions(false)]);
});

beforeEach(function () {
    Event::fake([AccountEventRecorded::class]);
});

test('unlinking locks the user within a transaction even without database transactions', function () {
    $user = $this->loggedInAndConfirmed();
    $this->link($user, 'github', 'gh-1');
    $this->link($user, 'google', 'go-1');
    $levels = [];
    DB::listen(function ($query) use (&$levels) {
        if (str_contains($query->sql, 'guardian_oauth_identities')) {
            $levels[] = $query->connection->transactionLevel();
        }
    });

    app(UnlinkOAuthProvider::class)($user, 'github');

    expect($levels)->not->toBeEmpty();
    expect($levels)->not->toContain(0);
});
