<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\Actions;

use Datalogix\Guardian\Actions\UpdatePassword;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Tests\TestCase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class UpdatePasswordActionTest extends TestCase
{
    protected function fortresses(): array
    {
        return [Fortress::make()->basic()->passwordUpdate()->plugin(OAuthPlugin::make(providers: ['github']))];
    }

    protected function signIn(array $attributes = [])
    {
        $user = $this->createUser(['password' => Hash::make('current-password-123'), ...$attributes]);
        $this->actingAs($user);

        return $user;
    }

    protected function errorsOf(callable $callback): array
    {
        try {
            $callback();
        } catch (ValidationException $exception) {
            return $exception->errors();
        }

        $this->fail('No validation error was thrown.');
    }

    public function test_a_confirmation_with_a_provider_stands_for_the_current_password(): void
    {
        $user = $this->signIn();
        Guardian::markPasswordConfirmed(via: 'oauth');

        $this->assertSame(['nullable', 'string'], UpdatePassword::rules()['current_password']);

        app(UpdatePassword::class)(['password' => 'new-password-123', 'password_confirmation' => 'new-password-123']);

        $this->assertTrue(Hash::check('new-password-123', $user->fresh()->password));
    }

    public function test_a_confirmation_with_a_provider_stands_for_one_change(): void
    {
        $this->signIn();
        Guardian::markPasswordConfirmed(via: 'oauth');

        app(UpdatePassword::class)(['password' => 'new-password-123', 'password_confirmation' => 'new-password-123']);

        $this->assertSame(['required', 'string'], UpdatePassword::rules()['current_password']);
        $this->assertTrue(Guardian::passwordWasRecentlyConfirmed());
    }

    public function test_a_confirmation_with_a_provider_stands_for_the_current_password_only_for_a_few_minutes(): void
    {
        $this->signIn();
        Guardian::markPasswordConfirmed(time() - UpdatePassword::OTHER_CONFIRMATION_SECONDS - 1, 'oauth');

        $this->assertSame('oauth', Guardian::passwordConfirmedVia());
        $this->assertSame(['required', 'string'], UpdatePassword::rules()['current_password']);
    }

    public function test_after_a_confirmation_with_a_provider_the_limit_is_told_under_the_new_password(): void
    {
        $this->signIn();
        Guardian::markPasswordConfirmed(via: 'oauth');

        for ($i = 0; $i <= Guardian::getPasswordUpdateFeature()->getMaxAttempts(); $i++) {
            // The current one again: refused, each attempt counts.
            $errors = $this->errorsOf(fn () => app(UpdatePassword::class)(['password' => 'current-password-123', 'password_confirmation' => 'current-password-123']));
        }

        $this->assertMatchesRegularExpression('/\\d+ seconds/', $errors['password'][0]);
    }

    public function test_a_confirmation_with_a_provider_stops_counting_once_it_expires(): void
    {
        $this->signIn();
        Guardian::markPasswordConfirmed(time() - config('auth.password_timeout', 10800) - 1, 'oauth');

        $this->assertNull(Guardian::passwordConfirmedVia());
        $this->assertSame(['required', 'string'], UpdatePassword::rules()['current_password']);
    }
}
