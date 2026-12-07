<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Session\Middleware\AuthenticateSession;

class AuthenticateBrowserSession extends AuthenticateSession
{
    public function handle($request, Closure $next): mixed
    {
        if (! $request->hasSession() || $request->user()) {
            return parent::handle($request, $next);
        }

        $response = $next($request);

        // Bind a new login to its password before any follow-up request.
        $this->storePasswordHashInSession($request);

        return $response;
    }
}
