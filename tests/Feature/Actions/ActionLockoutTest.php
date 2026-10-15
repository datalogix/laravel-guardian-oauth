<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\Actions;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianOAuth\Actions\CompleteOAuthRegistration;
use Datalogix\GuardianOAuth\Exceptions\OAuthException;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Tests\TestCase;
use Datalogix\GuardianPluginKit\Testing\Attributes\WithFortresses;
use Datalogix\GuardianPluginKit\Testing\Fixtures\Enums\CpfIdentifier;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class ActionLockoutTest extends TestCase
{
    protected function identifiedByCpf(): array
    {
        return [Fortress::make()->basic()->identifierKey(CpfIdentifier::Cpf)->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github']))];
    }

    protected function reachTheLimit(): void
    {
        Event::fake([Lockout::class]);

        // Every attempt finds the limit already reached.
        RateLimiter::shouldReceive('hit')->andReturn(PHP_INT_MAX);
        RateLimiter::shouldReceive('availableIn')->andReturn(42);
    }

    protected function assertLockedOut(string $exception, callable $action): void
    {
        try {
            $action();
            $this->fail('The action ran past its limit.');
        } catch (ValidationException $thrown) {
            $this->assertInstanceOf($exception, $thrown);
            $this->assertSame($exception::rateLimited(42)->errors(), $thrown->errors());
            Event::assertDispatched(Lockout::class);
        }
    }

    #[WithFortresses('identifiedByCpf')]
    public function test_complete_oauth_registration(): void
    {
        OAuthPlugin::get()->startPendingOAuthRegistration(
            provider: 'github',
            providerUserId: 'gh-1',
            email: 'pending@example.com',
            name: 'Pending User',
            avatar: null,
        );
        $this->reachTheLimit();

        $this->assertLockedOut(OAuthException::class, fn () => app(CompleteOAuthRegistration::class)(['login' => '529.982.247-25']));
    }
}
