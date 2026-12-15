<?php

namespace Datalogix\GuardianOAuth\Tests\Feature\Exceptions;

use Datalogix\GuardianOAuth\Exceptions\OAuthException;
use Illuminate\Validation\ValidationException;

test('the static factories carry an oauth error', function (string $factory, string $message) {
    $exception = OAuthException::{$factory}();

    expect($exception)->toBeInstanceOf(ValidationException::class);
    expect($exception->errors()['oauth'])->toBe([$message]);
})->with([
    'providerNotEnabled' => ['providerNotEnabled', 'The provider is not enabled.'],
    'unableToAuthenticate' => ['unableToAuthenticate', 'Unable to authenticate with the provider.'],
    'noAccountFound' => ['noAccountFound', 'No account was found for this provider.'],
    'emailAlreadyExists' => ['emailAlreadyExists', 'An account already exists for this e-mail.'],
    'manualLinkRequired' => ['manualLinkRequired', 'Manual account linking is required for this e-mail.'],
    'unableToRedirect' => ['unableToRedirect', 'Unable to redirect to the provider.'],
    'providerNotConfigured' => ['providerNotConfigured', 'This provider is not available right now.'],
    'identityAlreadyLinked' => ['identityAlreadyLinked', 'This account is already linked to another user.'],
    'registrationNotPending' => ['registrationNotPending', 'There is no pending registration to complete. Please log in again.'],
]);

test('cannot access carries the failed login error', function () {
    expect(OAuthException::cannotAccess()->errors()['oauth'])->toBe([__('auth.failed')]);
});

test('rate limited is told above the form', function () {
    $exception = OAuthException::rateLimited(15);

    expect($exception->errors()['oauth'])->toBe(['Too many attempts. Please try again in 15 seconds.']);
});
