<?php

namespace App\Actions;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ManageRoleAccess
{
    public const PERMISSION = 'roles.manage';

    public function setUserRole(User $actor, User $subject, Role $role, bool $grant): void
    {
        DB::transaction(function () use ($actor, $subject, $role, $grant): void {
            $this->lockAdministration($actor);

            $subject = User::query()->whereKey($subject->id)->lockForUpdate()->firstOrFail();
            abort_if($actor->is($subject) || $subject->hasPermission(self::PERMISSION), 403);

            abort_unless($this->canDelegateRole($actor, $role), 403);

            if ($grant && $subject->roles()->where('roles.code', $role->code === 'member' ? '<>' : '=', 'member')->exists()) {
                throw ValidationException::withMessages(['role_id' => __('role-access.incompatible_role')]);
            }

            $changed = $grant
                ? $subject->roles()->syncWithoutDetaching([$role->getKey()])['attached'] !== []
                : $subject->roles()->detach($role->getKey()) > 0;

            if ($changed) {
                $this->record($actor, $role, $grant, subject: $subject);
            }
        });
    }

    public function canDelegateRole(User $actor, Role $role): bool
    {
        return $role->permissions()->pluck('permissions.code')->every(
            fn (string $code): bool => $code !== self::PERMISSION && $actor->hasPermission($code),
        );
    }

    public function setRolePermission(User $actor, Role $role, Permission $permission, bool $grant): void
    {
        DB::transaction(function () use ($actor, $role, $permission, $grant): void {
            $this->lockAdministration($actor);

            abort_if($role->code === 'member'
                || $permission->code === self::PERMISSION
                || $role->permissions()->where('permissions.code', self::PERMISSION)->exists()
                || $actor->roles()->whereKey($role->getKey())->exists()
                || ! $actor->hasPermission($permission->code), 403);

            $changed = $grant
                ? $role->permissions()->syncWithoutDetaching([$permission->getKey()])['attached'] !== []
                : $role->permissions()->detach($permission->getKey()) > 0;

            if ($changed) {
                $this->record($actor, $role, $grant, permission: $permission);
            }
        });
    }

    private function lockAdministration(User $actor): void
    {
        Permission::query()->where('code', self::PERMISSION)->lockForUpdate()->firstOrFail();
        abort_unless($actor->hasPermission(self::PERMISSION), 403);
    }

    private function record(User $actor, Role $role, bool $grant, ?User $subject = null, ?Permission $permission = null): void
    {
        DB::table('role_access_events')->insert([
            'actor_id' => $actor->getKey(),
            'subject_id' => $subject?->getKey(),
            'role_id' => $role->getKey(),
            'permission_id' => $permission?->getKey(),
            'granted' => $grant,
            'occurred_at' => now(),
        ]);
    }
}
