<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\Actions;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Testing\Fixtures\Enums\CpfIdentifier;
use Datalogix\GuardianOAuth\Actions\CompleteOAuthRegistration;
use Datalogix\GuardianOAuth\Exceptions\OAuthException;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->identifierType(CpfIdentifier::Cpf)->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github']))]);
});

function reachTheLimit(): void
{
    Event::fake([Lockout::class]);

    // Every attempt finds the limit already reached.
    RateLimiter::shouldReceive('hit')->andReturn(PHP_INT_MAX);
    RateLimiter::shouldReceive('availableIn')->andReturn(42);
}

function assertLockedOut(string $exception, callable $action): void
{
    try {
        $action();
        test()->fail('The action ran past its limit.');
    } catch (ValidationException $thrown) {
        expect($thrown)->toBeInstanceOf($exception);
        expect($thrown->errors())->toBe($exception::rateLimited(42)->errors());
        Event::assertDispatched(Lockout::class);
    }
}

test('completing an oauth registration is locked out', function () {
    OAuthPlugin::get()->startPendingOAuthRegistration(
        provider: 'github',
        providerUserId: 'gh-1',
        email: 'pending@example.com',
        name: 'Pending User',
        avatar: null,
    );
    reachTheLimit();

    assertLockedOut(OAuthException::class, fn () => app(CompleteOAuthRegistration::class)(['identifier' => '529.982.247-25']));
});
