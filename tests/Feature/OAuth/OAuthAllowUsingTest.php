<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianOAuth\Actions\OAuthCallback;
use Datalogix\GuardianOAuth\Exceptions\OAuthException;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\OAuthIdentities;
use Datalogix\GuardianOAuth\Tests\Feature\OAuth\Concerns\MocksSocialite;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse;

use function Orchestra\Testbench\Pest\defineEnvironment;

uses(MocksSocialite::class);

pest()->group('socialite');

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(
        providers: ['github'],
        createUserIfMissing: true,
        oauthConnections: true,
        allowUsing: fn ($oauthUser, array $raw, string $provider) => $provider === 'github' && ($raw['hd'] ?? null) === 'company.test',
    ))]);
});

test('an allowed account registers', function () {
    $this->mockSocialiteUser('github', ['id' => 'gh-1', 'email' => 'ana@company.test', 'email_verified' => true, 'hd' => 'company.test']);

    app(OAuthCallback::class)('github');

    expect(Guardian::isAuthenticated())->toBeTrue();
});

test('another account neither registers nor logs in', function () {
    $user = $this->createUser(['email' => 'bia@other.test']);
    app(OAuthIdentities::class)->link(Guardian::getDefaultFortress(), $user, 'github', 'gh-2');
    $this->mockSocialiteUser('github', ['id' => 'gh-2', 'email' => 'bia@other.test', 'email_verified' => true]);

    try {
        app(OAuthCallback::class)('github');
        $this->fail('The account was let in.');
    } catch (OAuthException $exception) {
        expect($exception->errors())->toBe(OAuthException::notAllowed()->errors());
    }

    expect(Guardian::isAuthenticated())->toBeFalse();
    $this->assertDatabaseCount('users', 1);
});

test('another account is not linked', function () {
    $user = $this->createUser();
    $this->actingAs($user);
    Guardian::markPasswordConfirmed();

    $driver = \Mockery::mock(Provider::class);
    $driver->shouldReceive('redirect')->andReturn(new RedirectResponse('https://github.test/authorize'));
    $driver->shouldReceive('user')->andReturn($this->fakeSocialiteUser(['id' => 'gh-3', 'email' => 'someone@other.test']));
    Socialite::shouldReceive('driver')->andReturn($driver);

    $this->post(OAuthPlugin::get()->getOAuthConnectionsFeature()->getLinkUrl('github'));
    $this->get(OAuthPlugin::get()->getOAuthFeature()->getCallbackUrl('github'))
        ->assertRedirect(url('/account/connections'))
        ->assertSessionHasErrors(['oauth' => OAuthException::notAllowed()->errors()['oauth'][0]]);

    expect(app(OAuthIdentities::class)->linkedTo(Guardian::getDefaultFortress(), $user))->toBe([]);
});
