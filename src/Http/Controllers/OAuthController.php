<?php

namespace Datalogix\GuardianOAuth\Http\Controllers;

use Datalogix\Guardian\Exceptions\PasswordConfirmationException;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Response\Redirector;
use Datalogix\GuardianOAuth\Actions\ConfirmPasswordWithOAuth;
use Datalogix\GuardianOAuth\Actions\LinkOAuthProvider;
use Datalogix\GuardianOAuth\Actions\OAuthCallback as OAuthCallbackAction;
use Datalogix\GuardianOAuth\Actions\OAuthRedirect as OAuthRedirectAction;
use Datalogix\GuardianOAuth\Actions\StartOAuthConfirmation;
use Datalogix\GuardianOAuth\Actions\StartOAuthLink;
use Datalogix\GuardianOAuth\Exceptions\OAuthException;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\ValidationException;

class OAuthController
{
    public function redirect(string $provider)
    {
        try {
            return app(OAuthRedirectAction::class)($provider);
        } catch (OAuthException $exception) {
            return Redirector::redirectToLogin()
                ->withErrors($exception->errors());
        }
    }

    public function callback(string $provider)
    {
        if (Guardian::isAuthenticated()) {
            return (OAuthPlugin::get()->getPendingOAuthReturn()['purpose'] ?? null) === 'confirm'
                ? $this->confirmCallback($provider)
                : $this->linkCallback($provider);
        }

        try {
            $result = app(OAuthCallbackAction::class)($provider);

            return Guardian::respondToAuthenticationFlow($result, OAuthPlugin::get()->getOAuthFeature()->getResponse());
        } catch (ValidationException $exception) {
            // Also the second step refusing to start: going back would return to the provider.
            return Redirector::redirectToLogin()
                ->withErrors($exception->errors());
        }
    }

    public function link(string $provider)
    {
        try {
            return app(StartOAuthLink::class)(Guardian::user(), $provider);
        } catch (PasswordConfirmationException $exception) {
            $url = Guardian::passwordConfirmationUrl() ?? throw $exception;

            Session::put('url.intended', OAuthPlugin::get()->getOAuthConnectionsFeature()->getLinkUrl($provider));

            return Redirector::redirect($url);
        } catch (OAuthException $exception) {
            return Redirector::redirect(OAuthPlugin::get()->oauthConnectionsUrl())
                ->withErrors($exception->errors());
        }
    }

    public function confirm(string $provider)
    {
        try {
            return app(StartOAuthConfirmation::class)(Guardian::user(), $provider);
        } catch (OAuthException $exception) {
            return Redirector::redirect(Guardian::passwordConfirmationUrl())
                ->withErrors($exception->errors());
        }
    }

    protected function confirmCallback(string $provider)
    {
        try {
            app(ConfirmPasswordWithOAuth::class)(Guardian::user(), $provider);
        } catch (OAuthException $exception) {
            return Redirector::redirect(Guardian::passwordConfirmationUrl())
                ->withErrors($exception->errors());
        }

        return app(Guardian::getPasswordConfirmationFeature()->getResponse());
    }

    protected function linkCallback(string $provider)
    {
        try {
            $provider = app(LinkOAuthProvider::class)(Guardian::user(), $provider);
        } catch (OAuthException $exception) {
            return Redirector::redirect(OAuthPlugin::get()->oauthConnectionsUrl())
                ->withErrors($exception->errors());
        }

        return app(OAuthPlugin::get()->getOAuthConnectionsFeature()->getResponse(), ['provider' => $provider, 'linked' => true]);
    }
}
