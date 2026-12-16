<?php

namespace Datalogix\GuardianOAuth\Http\Controllers;

use Datalogix\Guardian\Exceptions\PasswordConfirmationException;
use Datalogix\Guardian\Framework\Inertia\InertiaAdapter;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Routing\Redirector;
use Datalogix\GuardianOAuth\Actions\ConfirmPasswordWithOAuth;
use Datalogix\GuardianOAuth\Actions\LinkOAuthProvider;
use Datalogix\GuardianOAuth\Actions\OAuthCallback as OAuthCallbackAction;
use Datalogix\GuardianOAuth\Actions\OAuthRedirect as OAuthRedirectAction;
use Datalogix\GuardianOAuth\Actions\StartOAuthConfirmation;
use Datalogix\GuardianOAuth\Actions\StartOAuthLink;
use Datalogix\GuardianOAuth\Exceptions\OAuthException;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Datalogix\GuardianOAuth\Support\OAuth\PostedOAuthCallbacks;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\RedirectResponse;

class OAuthController
{
    /**
     * @return RedirectResponse
     */
    public function redirect(string $provider)
    {
        try {
            return app(OAuthRedirectAction::class)($provider);
        } catch (OAuthException $exception) {
            return Redirector::redirectToLogin()
                ->withErrors($exception->errors());
        }
    }

    /**
     * @return mixed
     */
    public function callback(string $provider)
    {
        $user = Guardian::user();

        // A user the fortress keeps out may log in with another account.
        if ($user instanceof Authenticatable && Guardian::canAccess($user)) {
            return (OAuthPlugin::get()->getPendingOAuthReturn()['purpose'] ?? null) === 'confirm'
                ? $this->confirmCallback($provider)
                : $this->linkCallback($provider);
        }

        try {
            $result = app(OAuthCallbackAction::class)($provider);

            return $result->toResponse(OAuthPlugin::get()->getOAuthFeature()->getResponse());
        } catch (ValidationException $exception) {
            // Also the second step refusing to start: going back would return to the provider.
            return Redirector::redirectToLogin()
                ->withErrors($exception->errors());
        }
    }

    /**
     * Carried to the callback as a navigation, which sends the session cookie that a post from the provider's site doesn't.
     * The code, the state and the user's data stay in the cache, out of the URL: `RestorePostedOAuthCallback` gives them back.
     *
     * @return RedirectResponse
     */
    public function formPostCallback(Request $request, string $provider)
    {
        abort_unless(OAuthPlugin::get()->hasOAuthProvider($provider), 404);

        // A post too large to keep gets an empty key: the callback then fails like a stale state.
        $key = app(PostedOAuthCallbacks::class)->put($request->post()) ?? '';

        return redirect()->to(OAuthPlugin::get()->getOAuthFeature()->getCallbackUrl($provider).'?'.Arr::query([PostedOAuthCallbacks::QUERY_KEY => $key]), 303);
    }

    /**
     * @return mixed
     */
    public function link(Request $request, string $provider)
    {
        try {
            return $this->leaveForProvider(app(StartOAuthLink::class)($this->user(), $provider), $request);
        } catch (PasswordConfirmationException $exception) {
            // Back to the page, to link from there: coming back is a GET, which starts no link.
            return Guardian::redirectToPasswordConfirmation($exception, (string) OAuthPlugin::get()->getOAuthConnectionsUrl());
        } catch (OAuthException $exception) {
            return Redirector::redirect(OAuthPlugin::get()->getOAuthConnectionsUrl())
                ->withErrors($exception->errors());
        }
    }

    /**
     * @return mixed
     */
    public function confirm(Request $request, string $provider)
    {
        try {
            return $this->leaveForProvider(app(StartOAuthConfirmation::class)($this->user(), $provider), $request);
        } catch (OAuthException $exception) {
            return Redirector::redirect(Guardian::getConfirmPasswordUrl())
                ->withErrors($exception->errors());
        }
    }

    /**
     * An Inertia visit can't follow a redirect to the provider: the browser is told to go there.
     */
    protected function leaveForProvider(RedirectResponse $response, Request $request): mixed
    {
        return InertiaAdapter::adaptRedirect(redirect()->away($response->getTargetUrl()), $request);
    }

    /**
     * @return mixed
     */
    protected function confirmCallback(string $provider)
    {
        try {
            app(ConfirmPasswordWithOAuth::class)($this->user(), $provider);
        } catch (OAuthException $exception) {
            return Redirector::redirect(Guardian::getConfirmPasswordUrl())
                ->withErrors($exception->errors());
        }

        return Guardian::getConfirmPasswordFeature()->makeResponse();
    }

    /**
     * @return mixed
     */
    protected function linkCallback(string $provider)
    {
        try {
            $provider = app(LinkOAuthProvider::class)($this->user(), $provider);
        } catch (OAuthException $exception) {
            return Redirector::redirect(OAuthPlugin::get()->getOAuthConnectionsUrl())
                ->withErrors($exception->errors());
        }

        return OAuthPlugin::get()->getOAuthConnectionsFeature()->makeResponse(['provider' => $provider, 'linked' => true]);
    }

    /**
     * Behind the `auth` middleware of the fortress.
     */
    private function user(): Model&Authenticatable
    {
        /** @var Model&Authenticatable $user */
        $user = Guardian::user();

        return $user;
    }
}
