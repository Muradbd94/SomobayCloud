<?php

namespace App\Http\Controllers\Settings;

use App\Actions\ManageRoleAccess;
use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RoleAccessController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('role-access/index', [
            'copy' => __('role-access'),
            'accounts' => User::query()->whereKeyNot($request->user()->id)
                ->with('roles:id,code,name')->orderBy('name')->orderBy('id')->paginate(20)
                ->through(fn (User $account) => [
                    'id' => $account->id,
                    'name' => $account->name,
                    'identifier' => $account->member_number ?? $account->email ?? $account->mobile,
                    'roles' => $account->roles->pluck('name')->all(),
                ]),
            'roles' => Role::query()->with('permissions:id,code')->orderBy('name')->get(),
            'permissions' => Permission::query()->where('code', '<>', ManageRoleAccess::PERMISSION)->orderBy('code')->get(['id', 'code']),
        ]);
    }

    public function updateUserRole(Request $request, ManageRoleAccess $access): RedirectResponse
    {
        $data = $request->validate([
            'subject_id' => ['required', 'integer', 'exists:users,id'],
            'role_id' => ['required', 'integer', 'exists:roles,id'],
            'granted' => ['required', 'boolean'],
        ]);

        $access->setUserRole(
            $request->user(),
            User::query()->whereKey($data['subject_id'])->firstOrFail(),
            Role::query()->whereKey($data['role_id'])->firstOrFail(),
            $request->boolean('granted'),
        );

        return $this->updated();
    }

    public function updateRolePermission(Request $request, ManageRoleAccess $access): RedirectResponse
    {
        $data = $request->validate([
            'role_id' => ['required', 'integer', 'exists:roles,id'],
            'permission_id' => ['required', 'integer', 'exists:permissions,id'],
            'granted' => ['required', 'boolean'],
        ]);

        $access->setRolePermission(
            $request->user(),
            Role::query()->whereKey($data['role_id'])->firstOrFail(),
            Permission::query()->whereKey($data['permission_id'])->firstOrFail(),
            $request->boolean('granted'),
        );

        return $this->updated();
    }

    private function updated(): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __('role-access.updated')]);

        return back();
    }
}
