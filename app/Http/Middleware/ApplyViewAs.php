<?php

namespace App\Http\Middleware;

use App\Actions\ViewAs;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Swaps in the viewed account for read-only requests after the real session has been authenticated.
 */
class ApplyViewAs
{
    private const ALLOWED_WRITES = ['view-as.stop', 'logout', 'locale.update'];

    public function handle(Request $request, Closure $next): Response
    {
        $state = $request->hasSession() ? $request->session()->get(ViewAs::SESSION_KEY) : null;
        if (! is_array($state)) {
            return $next($request);
        }

        $actor = $request->user();
        $target = is_int($state['target'] ?? null) ? User::query()->whereKey($state['target'])->first() : null;
        // End the view if the real account changed, lost permission, or the target became unavailable.
        if (! $actor instanceof User || $actor->id !== ($state['actor'] ?? null) || ! $actor->hasPermission(ViewAs::PERMISSION)
            || $actor->isSuspended() || $target === null || $target->isSuspended() || $target->must_change_password) {
            app(ViewAs::class)->stop($request->session());

            return $next($request);
        }

        $request->attributes->set('view_as_actor', $actor);
        if (! $request->isMethodSafe()) {
            if ($request->routeIs(...self::ALLOWED_WRITES)) {
                return $next($request);
            }
            abort(403, __('view-as.read_only'));
        }

        Auth::setUser($target);
        try {
            return $next($request);
        } finally {
            // Never leave the viewed account on the guard beyond this request (long-lived workers, tests).
            Auth::setUser($actor);
        }
    }
}
