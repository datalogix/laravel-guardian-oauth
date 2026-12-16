<?php

namespace Datalogix\GuardianOAuth\Http\Middleware;

use Closure;
use Datalogix\GuardianOAuth\Support\OAuth\PostedOAuthCallbacks;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * For the OAuth callback: gives it what the provider posted, kept by `formPostCallback()`, whichever controller answers it.
 */
class RestorePostedOAuthCallback
{
    public function handle(Request $request, Closure $next): Response
    {
        app(PostedOAuthCallbacks::class)->restore($request);

        return $next($request);
    }
}
