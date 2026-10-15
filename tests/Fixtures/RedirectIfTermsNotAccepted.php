<?php

namespace Datalogix\GuardianOAuth\Tests\Fixtures;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Users named "Needs Terms" accept the terms before reaching any signed-in page.
 */
class RedirectIfTermsNotAccepted
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->name === 'Needs Terms') {
            return redirect('/terms');
        }

        return $next($request);
    }
}
