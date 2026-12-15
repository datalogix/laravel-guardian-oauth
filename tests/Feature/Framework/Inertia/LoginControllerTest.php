<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\Framework\Inertia;

// The fortress of InertiaTestCase has the GitHub provider.
test('the login and register pages list the oauth providers', function () {
    $providers = [['name' => 'github', 'driver' => 'github', 'label' => 'GitHub', 'url' => url('/oauth/github/redirect')]];

    $this->assertInertiaPage($this->inertiaGet('/login'), 'Guardian/Login', ['oauthProviders' => $providers]);
    $this->assertInertiaPage($this->inertiaGet('/register'), 'Guardian/Register', ['oauthProviders' => $providers]);
});
