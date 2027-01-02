<?php

namespace App\Http\Middleware;

use App\Domain\Onboarding\SiteInstallation;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends the user to the onboarding while the current directory has no site to edit.
 */
class RedirectToOnboarding
{
    public function __construct(private SiteInstallation $installation) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->installation->exists()) {
            return redirect()->route('onboarding');
        }

        return $next($request);
    }
}
