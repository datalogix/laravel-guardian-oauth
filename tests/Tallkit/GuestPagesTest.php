<?php

namespace Datalogix\GuardianOAuth\Tests\Tallkit;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;

use function Orchestra\Testbench\Pest\defineEnvironment;

/**
 * The drawing of an icon of tallkit: the classes of its size depend on where it is.
 */
function icon(string $name): string
{
    return strstr(trim(Blade::render('<tk:icon :name="$name" />', ['name' => $name])), 'viewBox=');
}

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->product()->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github']))->default()]);
});

test('login', function () {
    $this->assertRendersInBothLanguages(fn () => $this->get('/login'), [
        'Enter your details to access your account',
        'Remember me',
        'Forgot your password?',
        'Or continue with',
    ], ['GitHub']);
});

test('login shows why a provider failed', function () {
    $this->withSession(['errors' => (new ViewErrorBag)->put('default', new MessageBag(['oauth' => ['The provider said no.']]))])
        ->get('/login')
        ->assertOk()
        ->assertSee('The provider said no.');
});

test('register', function () {
    $this->assertRendersInBothLanguages(fn () => $this->get('/register'), [
        'Create an account',
        'Enter your details to get started',
        'Confirm password',
        'Or register with',
    ], ['GitHub']);
});

test('the slots of completing the registration are placed like those of the inertia page', function () {
    OAuthPlugin::get()->startPendingOAuthRegistration(provider: 'github', providerUserId: 'gh-1', email: 'new@example.com', name: 'New User', avatar: null);
    Guardian::getCurrentOrDefaultFortress()
        ->slot('oauth-complete-registration.before', 'before', livewire: fn () => '<p>slot: before</p>')
        ->slot('oauth-complete-registration.after', 'after', livewire: fn () => '<p>slot: after</p>');

    $this->get('/oauth/complete-registration')->assertOk()->assertSeeInOrder([
        'Complete your registration',
        'slot: before',
        'Complete registration',
        'slot: after',
    ], false);
});

test('the button of a provider has the icon of its driver', function () {
    $this->get('/login')->assertOk()->assertSee(icon('logos:github-icon'), false);
});

test('completing the registration asks the identifier only when it cannot be made up', function () {
    OAuthPlugin::get()->startPendingOAuthRegistration(provider: 'github', providerUserId: 'gh-1', email: 'new@example.com', name: 'New User', avatar: null);

    $this->assertRendersInBothLanguages(fn () => $this->get('/oauth/complete-registration'), [
        'Complete your registration',
        ['Logged in with :provider as :email. We just need a bit more information to finish creating your account.', ['provider' => 'GitHub', 'email' => 'new@example.com']],
        'Complete registration',
    ]);
    $this->get('/oauth/complete-registration')->assertSee('name="identifier"', false);

    OAuthPlugin::get()->startPendingOAuthRegistration(provider: 'github', providerUserId: 'gh-1', email: 'new@example.com', name: 'New User', avatar: null, asksIdentifier: false);
    Guardian::getCurrentOrDefaultFortress()->slot('register.fields', 'terms', livewire: fn () => '<input name="fields[terms]" type="checkbox">');

    $this->get('/oauth/complete-registration')->assertOk()
        ->assertDontSee('name="identifier"', false)
        ->assertSeeInOrder(['name="fields[terms]"', 'Complete registration'], false);
});
