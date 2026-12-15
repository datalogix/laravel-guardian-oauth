<?php

namespace Datalogix\GuardianOAuth\Tests\Feature;

use Closure;
use Datalogix\Guardian\Exceptions\EmailVerificationConfigurationException;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\FortressRegistry;
use Datalogix\GuardianOAuth\Exceptions\OAuthConfigurationException;
use Datalogix\GuardianOAuth\OAuthPlugin;

test('validate throws when an oauth provider has no credentials', function () {
    $registry = new FortressRegistry;
    $registry->register(
        Fortress::make()->id('default')->default()->plugin(OAuthPlugin::make(providers: ['unconfigured-provider']))
    );

    $this->expectException(OAuthConfigurationException::class);
    $this->expectExceptionMessage(OAuthConfigurationException::providerNotConfigured('default', 'unconfigured-provider', 'services.unconfigured-provider')->getMessage());

    $registry->validate();
});

test('validate passes when the oauth provider is configured', function () {
    $this->expectNotToPerformAssertions();

    $registry = new FortressRegistry;
    $registry->register(
        Fortress::make()->id('default')->default()->emailVerification(isRequired: false)->plugin(OAuthPlugin::make(providers: ['github']))
    );

    $registry->validate();
});

test('validate throws when new users must verify their e-mail without a verify route', function (Closure $fortress) {
    $registry = new FortressRegistry;
    $registry->register($fortress());

    $this->expectException(EmailVerificationConfigurationException::class);
    $this->expectExceptionMessage('MustVerifyEmail');

    $registry->validate();
})->with([
    'social login creating users' => [fn () => Fortress::make()->id('default')->default()->plugin(OAuthPlugin::make(providers: ['github'], createUserIfMissing: true))],
]);

test('validate passes when new users can verify their e-mail', function (Closure $fortress) {
    $this->expectNotToPerformAssertions();

    $registry = new FortressRegistry;
    $registry->register($fortress());

    $registry->validate();
})->with([
    'social login that creates no users' => [fn () => Fortress::make()->id('default')->default()->plugin(OAuthPlugin::make(providers: ['github'], createUserIfMissing: false))],
]);
