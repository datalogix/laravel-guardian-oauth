<?php

namespace Datalogix\GuardianOAuth\Http\Middleware;

use Closure;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Http\Middleware\RedirectIfAuthenticated;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Pipeline\Pipeline;
use Symfony\Component\HttpFoundation\Response;

/**
 * For the OAuth callback: a logged-in user comes back to it to link an account or confirm who they are.
 * The route also serves guests, so it cannot carry the auth middleware: a logged-in user goes through it here.
 */
class RedirectIfAuthenticatedUnlessOAuthReturn extends RedirectIfAuthenticated
{
    public function handle(Request $request, Closure $next, string ...$guards): Response
    {
        $user = Guardian::user();
        $pending = OAuthPlugin::get()->getPendingOAuthReturn();

        // A user the fortress keeps out is a guest here, as in the parent: it may log in with another account.
        if ($user instanceof Authenticatable && Guardian::canAccess($user) && $pending !== null) {
            return app(Pipeline::class)
                ->send($request)
                // Confirming is exempt from the requirements, as a requirement's page may ask for it.
                ->through($pending['purpose'] === 'confirm'
                    ? Guardian::getAuthenticatedMiddlewareBeforeRequirements()
                    : Guardian::getAuthenticatedMiddleware(allowing: ['email-verification']))
                ->then($next);
        }

        return parent::handle($request, $next, ...$guards);
    }
}
