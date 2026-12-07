<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireNewPassword
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->must_change_password
            && ! $request->routeIs('first-password.edit', 'first-password.update', 'logout')) {
            return to_route('first-password.edit');
        }

        return $next($request);
    }
}
