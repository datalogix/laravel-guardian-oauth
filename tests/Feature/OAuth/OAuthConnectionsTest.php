<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Events\AccountEventRecorded;
use Datalogix\Guardian\Exceptions\PasswordConfirmationException;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianOAuth\Actions\LinkOAuthProvider;
use Datalogix\GuardianOAuth\Actions\UnlinkOAuthProvider;
use Datalogix\GuardianOAuth\Enums\OAuthAccountEvent;
use Datalogix\GuardianOAuth\Exceptions\OAuthException;
use Datalogix\GuardianOAuth\Framework\Livewire\Pages\OAuthConnections;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthIdentities;
use Datalogix\GuardianOAuth\Tests\Concerns\ManagesOAuthConnections;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Hash;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Livewire\Livewire;
use Mockery;
use PDOException;
use Symfony\Component\HttpFoundation\RedirectResponse;

use function Orchestra\Testbench\Pest\defineEnvironment;

pest()->group('socialite');

uses(ManagesOAuthConnections::class);

defineEnvironment(function ($app) {
    $app['config']->set('services.google', ['client_id' => 'test-google-client-id', 'client_secret' => 'test-google-client-secret']);

    $this->withFortresses(fn (): array => [Fortress::make()->basic()->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github', 'google'], oauthConnections: true))]);
});

beforeEach(function () {
    Event::fake([AccountEventRecorded::class]);
});

test('the page lists the providers and which are linked', function () {
    $user = $this->createUser();
    $this->link($user, 'github', 'gh-1');

    $this->actingAs($user)->get('/account/connections')
        ->assertOk()
        ->assertSee('github:linked')
        ->assertSee('google:not linked');
})->group('livewire');

test('the page lists a linked provider the fortress no longer offers to unlink it', function () {
    $user = $this->createUser();
    $this->link($user, 'facebook', 'fb-1');

    $connections = OAuthPlugin::get()->getOAuthConnectionsFeature()->connectionsFor($user);

    expect(array_column($connections, 'provider'))->toBe(['github', 'google', 'facebook']);
    expect([$connections[2]['label'], $connections[2]['linked']])->toBe(['Facebook', true]);
});

test('the page is for logged in users', function () {
    $this->get('/account/connections')->assertRedirect(url('/login'));
});

test('linking asks for the password first', function () {
    $this->actingAs($this->createUser());

    $this->post(OAuthPlugin::get()->getOAuthConnectionsFeature()->getLinkUrl('github'))->assertRedirect(url('/confirm-password'));
    // Back to the page: a GET, like coming back from the confirmation, starts no link.
    expect(session('url.intended'))->toBe(url('/account/connections'));
});

test('only a post with the csrf token starts linking', function () {
    // Gives the router the middleware groups, as handling a request does.
    app(Kernel::class);
    $this->loggedInAndConfirmed();

    $this->get(OAuthPlugin::get()->getOAuthConnectionsFeature()->getLinkUrl('github'))->assertMethodNotAllowed();
    expect(OAuthPlugin::get()->getPendingOAuthReturn())->toBeNull();

    $route = app('router')->getRoutes()->getByName(OAuthPlugin::get()->getOAuthConnectionsFeature()->getEndpointName('link'));
    expect($route->methods())->toBe(['POST'])
        ->and(array_filter(app('router')->gatherRouteMiddleware($route), fn ($name) => is_string($name) && (is_a($name, ValidateCsrfToken::class, true) || is_a($name, 'Illuminate\\Foundation\\Http\\Middleware\\PreventRequestForgery', true))))->not->toBeEmpty();
});

test('the callback links the account of the provider', function () {
    $user = $this->loggedInAndConfirmed();
    $this->startLinking(account: ['id' => 'gh-42', 'email' => 'someone@github.test']);

    $this->get(OAuthPlugin::get()->getOAuthFeature()->getCallbackUrl('github'))
        ->assertRedirect(url('/account/connections'));

    expect(app(OAuthIdentities::class)->linkedTo(Guardian::getCurrentOrDefaultFortress(), $user))->toHaveKey('github');
    $this->assertAuthenticatedAs($user);
    Event::assertDispatched(AccountEventRecorded::class, fn (AccountEventRecorded $event) => $event->user->is($user) && $event->type === OAuthAccountEvent::OAuthLinked);
});

test('a session logged out meanwhile cannot finish linking', function () {
    $user = $this->loggedInAndConfirmed();
    $this->startLinking(account: ['id' => 'gh-42', 'email' => 'someone@github.test']);

    $user->forceFill(['password' => Hash::make('changed-elsewhere')])->save();

    $this->get(OAuthPlugin::get()->getOAuthFeature()->getCallbackUrl('github'))->assertRedirect(url('/login'));

    $this->assertGuest();
    expect(app(OAuthIdentities::class)->linkedTo(Guardian::getCurrentOrDefaultFortress(), $user))->toBe([]);
});

test('authorizing the same account again tells nobody', function () {
    $user = $this->loggedInAndConfirmed();
    $this->link($user, 'github', 'gh-42');
    $this->startLinking(account: ['id' => 'gh-42', 'email' => 'someone@github.test']);

    $this->get(OAuthPlugin::get()->getOAuthFeature()->getCallbackUrl('github'))->assertRedirect(url('/account/connections'));

    Event::assertNotDispatched(AccountEventRecorded::class, fn (AccountEventRecorded $event) => $event->type instanceof OAuthAccountEvent);
});

test('a callback nobody started sends a logged in user nowhere', function () {
    $user = $this->loggedInAndConfirmed();
    $this->mockSocialiteUser('github', ['id' => 'gh-42']);

    $this->get(OAuthPlugin::get()->getOAuthFeature()->getCallbackUrl('github'))->assertRedirect(url('/'));

    expect(app(OAuthIdentities::class)->linkedTo(Guardian::getCurrentOrDefaultFortress(), $user))->toBe([]);
});

test('a link started for another provider links nothing', function () {
    $user = $this->loggedInAndConfirmed();
    $this->startLinking('google', ['id' => 'gh-42']);

    $this->get(OAuthPlugin::get()->getOAuthFeature()->getCallbackUrl('github'))
        ->assertRedirect(url('/account/connections'))
        ->assertSessionHasErrors('oauth');

    expect(app(OAuthIdentities::class)->linkedTo(Guardian::getCurrentOrDefaultFortress(), $user))->toBe([]);
});

test('an account of the provider linked to someone else is refused', function () {
    $this->link($this->createUser(), 'github', 'gh-42');
    $user = $this->loggedInAndConfirmed();
    $this->startLinking(account: ['id' => 'gh-42']);

    $this->get(OAuthPlugin::get()->getOAuthFeature()->getCallbackUrl('github'))->assertSessionHasErrors('oauth');

    expect(app(OAuthIdentities::class)->linkedTo(Guardian::getCurrentOrDefaultFortress(), $user))->toBe([]);
});

test('unlinking removes the account and records a security event', function () {
    $user = $this->loggedInAndConfirmed();
    $this->link($user, 'github', 'gh-1');

    expect(app(UnlinkOAuthProvider::class)($user, 'github'))->toBeTrue();

    expect(app(OAuthIdentities::class)->linkedTo(Guardian::getCurrentOrDefaultFortress(), $user))->toBe([]);
    Event::assertDispatched(AccountEventRecorded::class, fn (AccountEventRecorded $event) => $event->user->is($user) && $event->type === OAuthAccountEvent::OAuthUnlinked);
});

test('unlinking counts the linked providers within the transaction that unlinks', function () {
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

test('unlinking asks for the password first', function () {
    $user = $this->createUser();
    $this->actingAs($user);
    $this->link($user, 'github', 'gh-1');

    expect(fn () => app(UnlinkOAuthProvider::class)($user, 'github'))->toThrow(PasswordConfirmationException::class);
});

test('a linked provider the fortress offers is a way to log in', function () {
    $user = $this->createUser();

    expect(Guardian::loginMethodsFor($user))->not->toContain('oauth');

    $this->link($user, 'github', 'gh-1');

    expect(Guardian::loginMethodsFor($user))->toContain('oauth');
});

test('the Livewire page unlinks and comes back', function () {
    $user = $this->loggedInAndConfirmed();
    $this->link($user, 'github', 'gh-1');

    Livewire::test(OAuthConnections::class)
        ->call('unlink', 'github')
        ->assertRedirect(url('/account/connections'));

    expect(app(OAuthIdentities::class)->linkedTo(Guardian::getCurrentOrDefaultFortress(), $user))->toBe([]);
})->group('livewire');

test('the Livewire page sends to the password confirmation', function () {
    $user = $this->createUser();
    $this->actingAs($user);
    $this->link($user, 'github', 'gh-1');

    Livewire::test(OAuthConnections::class)
        ->call('unlink', 'github')
        ->assertRedirect(url('/confirm-password'));
})->group('livewire');

test('a provider that fails to answer links nothing', function () {
    $user = $this->loggedInAndConfirmed();
    $driver = Mockery::mock(Provider::class);
    $driver->shouldReceive('redirect')->andReturn(new RedirectResponse('https://github.test/authorize'));
    $driver->shouldReceive('user')->andThrow(new \RuntimeException('provider rejected the request'));
    Socialite::shouldReceive('driver')->andReturn($driver);

    $this->post(OAuthPlugin::get()->getOAuthConnectionsFeature()->getLinkUrl('github'));
    $this->get(OAuthPlugin::get()->getOAuthFeature()->getCallbackUrl('github'))->assertSessionHasErrors('oauth');

    expect(app(OAuthIdentities::class)->linkedTo(Guardian::getCurrentOrDefaultFortress(), $user))->toBe([]);
});

test('an account without an id links nothing', function () {
    $user = $this->loggedInAndConfirmed();
    $this->startLinking(account: ['id' => '']);

    $this->get(OAuthPlugin::get()->getOAuthFeature()->getCallbackUrl('github'))->assertSessionHasErrors('oauth');

    expect(app(OAuthIdentities::class)->linkedTo(Guardian::getCurrentOrDefaultFortress(), $user))->toBe([]);
});

test('a provider that fails to redirect sends back to the page', function () {
    $this->loggedInAndConfirmed();
    $driver = Mockery::mock(Provider::class);
    $driver->shouldReceive('redirect')->andThrow(new \RuntimeException('provider is down'));
    Socialite::shouldReceive('driver')->andReturn($driver);

    $this->post(OAuthPlugin::get()->getOAuthConnectionsFeature()->getLinkUrl('github'))
        ->assertRedirect(url('/account/connections'))
        ->assertSessionHasErrors('oauth');
});

test('unlinking a provider that is not linked does nothing', function () {
    $user = $this->loggedInAndConfirmed();

    expect(app(UnlinkOAuthProvider::class)($user, 'github'))->toBeFalse();

    Livewire::test(OAuthConnections::class)->call('unlink', 'github')->assertNoRedirect();
    Event::assertNotDispatched(AccountEventRecorded::class, fn (AccountEventRecorded $event) => $event->type instanceof OAuthAccountEvent);
})->group('livewire');

test('the page has its own url', function () {
    expect(OAuthPlugin::get()->getOAuthConnectionsUrl())->toBe(url('/account/connections'));
});

test('an identity linked meanwhile to another account is told as such', function () {
    Exceptions::fake();
    $user = $this->loggedInAndConfirmed();
    OAuthPlugin::get()->startPendingOAuthReturn('link', $user, 'github');
    $this->mockSocialiteUser('github', ['id' => 'gh-race']);

    $identities = Mockery::mock(OAuthIdentities::class);
    $identities->shouldReceive('find')->andReturn(null);
    $identities->shouldReceive('link')->once()->andThrow(
        new QueryException('sqlite', 'insert into "guardian_oauth_identities" ...', [], new PDOException('UNIQUE constraint failed'))
    );
    $this->app->instance(OAuthIdentities::class, $identities);

    try {
        app(LinkOAuthProvider::class)($user, 'github');
        $this->fail('The link was not refused.');
    } catch (OAuthException $exception) {
        expect($exception->getMessage())->toBe(OAuthException::identityAlreadyLinked()->getMessage());
    }

    Exceptions::assertReported(QueryException::class);
});

test('the Livewire page unlinks nothing without a logged in user', function () {
    expect((new OAuthConnections)->unlink('github'))->toBeNull();
})->group('livewire');
