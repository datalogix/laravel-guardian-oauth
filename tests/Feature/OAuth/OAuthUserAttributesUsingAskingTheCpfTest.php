<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\OAuth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Testing\Fixtures\Enums\CpfIdentifier;
use Datalogix\Guardian\Testing\Fixtures\User;
use Datalogix\GuardianOAuth\Actions\CompleteOAuthRegistration;
use Datalogix\GuardianOAuth\Actions\OAuthCallback;
use Datalogix\GuardianOAuth\Tests\Concerns\MakesOAuthPluginWithUserAttributes;
use Datalogix\GuardianOAuth\Tests\Feature\OAuth\Concerns\MocksSocialite;

use function Orchestra\Testbench\Pest\defineEnvironment;

uses(MocksSocialite::class, MakesOAuthPluginWithUserAttributes::class);

pest()->group('socialite');

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->identifierType(CpfIdentifier::Cpf)->emailVerification(isRequired: false)->plugin($this->pluginWithUserAttributes())]);
});

test('the attributes are kept until the registration is completed', function () {
    $this->mockSocialiteUser('github', ['id' => 'gh-1', 'email' => 'ana@example.com', 'email_verified' => true, 'nickname' => 'ana', 'given_name' => 'Ana', 'family_name' => 'Lima']);

    app(OAuthCallback::class)('github');
    app(CompleteOAuthRegistration::class)(['identifier' => '529.982.247-25']);

    $user = User::whereEmail('ana@example.com')->firstOrFail();
    expect($user->name)->toBe('Ana Lima')
        ->and($user->username)->toBe('github-ana')
        ->and($user->cpf)->toBe('52998224725');
});
