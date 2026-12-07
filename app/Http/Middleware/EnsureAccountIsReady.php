<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;

class EnsureAccountIsReady extends EnsureEmailIsVerified
{
    public function handle($request, Closure $next, $redirectToRoute = null): mixed
    {
        $user = $request->user();

        if ($user instanceof User && $user->email === null) {
            abort_unless($user->hasNonEmailIdentifier(), 403);

            return $next($request);
        }

        return parent::handle($request, $next, $redirectToRoute);
    }
}
