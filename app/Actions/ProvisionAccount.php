<?php

namespace App\Actions;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProvisionAccount
{
    public const PERMISSION = 'accounts.provision';

    public function __construct(private readonly ManageRoleAccess $roleAccess) {}

    /**
     * @param  array{name: string, email: string|null, mobile: string|null, member_number: string|null}  $identity
     */
    public function execute(User $actor, Role $role, array $identity): string
    {
        try {
            return DB::transaction(function () use ($actor, $role, $identity): string {
                Permission::query()->where('code', ManageRoleAccess::PERMISSION)->lockForUpdate()->firstOrFail();
                abort_unless($actor->hasPermission(self::PERMISSION)
                    && $role->code !== 'super-admin'
                    && $this->roleAccess->canDelegateRole($actor, $role), 403);

                $password = Str::password(24, symbols: false);
                $subject = (new User)->forceFill($identity);
                $subject->replacePassword($password, temporary: true);
                $subject->roles()->attach($role);

                $event = ['actor_id' => $actor->id, 'subject_id' => $subject->id, 'occurred_at' => now()];
                DB::table('account_access_events')->insert([...$event, 'action' => 'provision']);
                DB::table('role_access_events')->insert([...$event, 'role_id' => $role->getKey(), 'granted' => true]);

                return $password;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['identity' => __('account-provision.duplicate')]);
        }
    }
}
