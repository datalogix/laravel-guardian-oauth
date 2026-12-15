<?php

namespace Datalogix\GuardianOAuth\Tests\Unit\Exceptions;

use Datalogix\Guardian\Exceptions\GuardianException;
use Datalogix\GuardianOAuth\Exceptions\OAuthConfigurationException;

test('the oauth exception of a provider not configured names every credential its config can have', function () {
    $exception = OAuthConfigurationException::providerNotConfigured('default', 'github', 'services.github');

    expect($exception)->toBeInstanceOf(GuardianException::class)
        ->and($exception->getMessage())->toContain('[default]', '[github]', "config('services.github')", 'client_id', 'key', 'client_secret', 'secret', 'private_key');
});

test('the oauth exception of a provider not configured by an array given with it', function () {
    $exception = OAuthConfigurationException::providerNotConfigured('default', 'github');

    expect($exception->getMessage())->toContain('the config array given with it')
        ->not->toContain('config(');
});

test('the oauth exception of a manual link without connections names both options', function () {
    $exception = OAuthConfigurationException::manualLinkNeedsConnections('default');

    expect($exception->getMessage())->toContain('[default]', 'emailCollisionPolicy: require_manual_link', 'oauthConnections: true');
});

test('the oauth exception of connections with a controller of its own names the connections option', function () {
    $exception = OAuthConfigurationException::connectionsNeedGuardianController('default', 'App\\OAuthController');

    expect($exception->getMessage())->toContain('[default]', '[App\\OAuthController]', 'oauthConnections: true', 'oauthConnections: false')
        ->not->toContain('oauthConnections()');
});
