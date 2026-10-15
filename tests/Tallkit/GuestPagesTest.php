<?php

namespace Datalogix\GuardianOAuth\Tests\Tallkit;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianPluginKit\Testing\Attributes\WithFortresses;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use PHPUnit\Framework\Attributes\Group;

#[Group('tallkit')]
class GuestPagesTest extends TallkitTestCase
{
    protected function fortresses(): array
    {
        return [Fortress::make()->product()->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github']))->default()];
    }

    public function test_login(): void
    {
        $this->assertRendersInBothLanguages(fn () => $this->get('/login'), [
            'Enter your details to access your account',
            'Remember me',
            'Forgot your password?',
            'Or continue with',
        ], same: ['GitHub']);
    }

    public function test_login_shows_why_a_provider_failed(): void
    {
        $this->withSession(['errors' => (new ViewErrorBag)->put('default', new MessageBag(['oauth' => ['The provider said no.']]))])
            ->get('/login')
            ->assertOk()
            ->assertSee('The provider said no.');
    }

    public function test_sign_up(): void
    {
        $this->assertRendersInBothLanguages(fn () => $this->get('/sign-up'), [
            'Create an account',
            'Enter your details to get started',
            'Confirm password',
            'Or sign up with',
        ], same: ['GitHub']);
    }

    protected function withAnAdminFortress(): array
    {
        return [...$this->fortresses(), Fortress::make()->admin()->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github']))];
    }

    #[WithFortresses('withAnAdminFortress')]
    public function test_the_provider_buttons_lead_to_the_fortress_of_the_page(): void
    {
        $this->get('/admin/login')->assertOk()->assertSee(url('/admin/oauth/github/redirect'), false);
    }
}
