<?php

namespace Datalogix\GuardianOAuth\Http\Middleware;

use Closure;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Http\Middleware\RedirectIfAuthenticated;
use Datalogix\GuardianOAuth\OAuthPlugin;
use Illuminate\Http\Request;
use Illuminate\Pipeline\Pipeline;
use Symfony\Component\HttpFoundation\Response;

/**
 * For the OAuth callback: a signed-in user comes back to it to link an account or confirm who they are.
 * The route also serves guests, so it cannot carry the auth middleware: a signed-in user goes through it here.
 */
class RedirectIfAuthenticatedUnlessOAuthReturn extends RedirectIfAuthenticated
{
    public function handle(Request $request, Closure $next, string ...$guards): Response
    {
        if (Guardian::isAuthenticated() && OAuthPlugin::get()->getPendingOAuthReturn() !== null) {
            return app(Pipeline::class)
                ->send($request)
                ->through(Guardian::getAuthenticatedRouteMiddleware(emailVerified: false))
                ->then($next);
        }

        return parent::handle($request, $next, ...$guards);
    }
}
