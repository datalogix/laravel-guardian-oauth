<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\PostAuthenticationFlow;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Tests\TestCase;
use Datalogix\GuardianPluginKit\Testing\Fixtures\Enums\CpfIdentifier;
use PHPUnit\Framework\Attributes\Group;

#[Group('socialite')]
class OAuthCompleteRegistrationMiddlewareTest extends TestCase
{
    protected function fortresses(): array
    {
        return [Fortress::make()->basic()->identifierKey(CpfIdentifier::Cpf)->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github']))];
    }

    public function test_the_page_redirects_to_login_without_a_pending_registration(): void
    {
        $response = $this->get('/oauth/complete-registration');

        $response->assertRedirect();
        $this->assertStringContainsString('/login', $response->headers->get('Location'));
    }

    public function test_the_page_is_not_remembered_as_the_intended_url(): void
    {
        session()->put('url.intended', url('/dashboard'));

        $this->get('/oauth/complete-registration')->assertRedirect();

        $this->assertSame(url('/dashboard'), session('url.intended'));
    }

    public function test_the_page_is_accessible_with_a_pending_registration(): void
    {
        OAuthPlugin::get()->startPendingOAuthRegistration(
            provider: 'github',
            providerUserId: 'gh-1',
            email: 'pending@example.com',
            name: 'Pending',
            avatar: null,
        );

        $response = $this->get('/oauth/complete-registration');

        $response->assertOk();
    }

    protected function startPendingRegistration(): void
    {
        OAuthPlugin::get()->startPendingOAuthRegistration(
            provider: 'github',
            providerUserId: 'gh-1',
            email: 'pending@example.com',
            name: 'Pending',
            avatar: null,
        );
    }

    public function test_a_signed_in_user_is_sent_home(): void
    {
        $this->startPendingRegistration();

        $this->actingAs($this->createUser())->get('/oauth/complete-registration')->assertRedirect(Guardian::getHomeUrl());
    }

    public function test_signing_in_another_way_drops_the_pending_registration(): void
    {
        $this->startPendingRegistration();

        app(PostAuthenticationFlow::class)->finalize($this->createUser());

        $this->assertFalse(OAuthPlugin::get()->hasPendingOAuthRegistration());
    }
}
