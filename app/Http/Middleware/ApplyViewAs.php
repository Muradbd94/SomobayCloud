<?php

namespace App\Http\Middleware;

use App\Actions\ViewAs;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Acts as the viewed account after the real session has been authenticated. Requests run with the viewed
 * account's own permissions; every change is recorded against the administrator's View as session.
 */
class ApplyViewAs
{
    /** Routes that always run as the real administrator. */
    private const AS_ADMINISTRATOR = ['view-as.*', 'logout', 'password.confirm.store', 'locale.update'];

    /** The viewed account's own sign-in security cannot be changed by someone acting as it. */
    private const BLOCKED = [
        'user-password.update', 'profile.update', 'profile.destroy', 'two-factor.*', 'passkey.store', 'passkey.destroy',
        'account-preferences.password-confirmation', 'first-password.update',
    ];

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
        if ($request->routeIs(...self::AS_ADMINISTRATOR)) {
            return $next($request);
        }
        if ($request->routeIs(...self::BLOCKED)) {
            abort(403, __('view-as.security_blocked'));
        }

        Auth::setUser($target);
        try {
            $response = $next($request);
            if (! $request->isMethodSafe()) {
                DB::table('view_as_actions')->insert([
                    'view_as_session_id' => $state['id'], 'method' => $request->method(), 'route' => $request->route()?->getName(),
                    'path' => mb_substr('/'.$request->path(), 0, 500), 'status' => $response->getStatusCode(), 'created_at' => now(),
                ]);
            }

            return $response;
        } finally {
            // Never leave the viewed account on the guard beyond this request (long-lived workers, tests).
            Auth::setUser($actor);
        }
    }
}
