<?php

namespace App\Actions;

use App\Models\User;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Read-only "View as": an authorized administrator sees the application as another account would.
 * The real session stays the administrator's; writes are blocked so approvals and separation of duties
 * cannot be bypassed. Every session is audited.
 */
class ViewAs
{
    public const PERMISSION = 'accounts.view-as';

    public const SESSION_KEY = 'view_as';

    public function start(Session $session, User $actor, User $target, string $reason): void
    {
        if ($actor->isSuspended() || $actor->must_change_password || ! $actor->hasPermission(self::PERMISSION)) {
            throw new AuthorizationException;
        }
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 255) {
            throw new InvalidArgumentException('A reason is required.');
        }
        if ($session->has(self::SESSION_KEY)) {
            throw new DomainException('Stop the current view before starting another.');
        }
        if ($target->is($actor) || $target->isSuspended() || $target->must_change_password || $target->hasPermission(self::PERMISSION)) {
            throw new DomainException('This account cannot be viewed.');
        }

        $id = DB::table('view_as_sessions')->insertGetId([
            'actor_id' => $actor->id, 'target_id' => $target->id, 'reason' => $reason, 'started_at' => now(),
        ]);
        $session->put(self::SESSION_KEY, ['id' => $id, 'actor' => $actor->id, 'target' => $target->id]);
    }

    public function stop(Session $session): void
    {
        $state = $session->pull(self::SESSION_KEY);
        if (is_array($state) && isset($state['id'])) {
            DB::table('view_as_sessions')->where('id', $state['id'])->whereNull('ended_at')->update(['ended_at' => now()]);
        }
    }
}
