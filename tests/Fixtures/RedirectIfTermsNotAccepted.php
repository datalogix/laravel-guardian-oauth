<?php

namespace Datalogix\GuardianOAuth\Tests\Fixtures;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Users named "Needs Terms" accept the terms before reaching any logged-in page.
 */
class RedirectIfTermsNotAccepted
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->getAttribute('name') === 'Needs Terms') {
            return redirect('/terms');
        }

        return $next($request);
    }
}
