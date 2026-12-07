<?php

namespace App\Http\Controllers\Settings;

use App\Actions\ManageRoleAccess;
use App\Actions\ProvisionAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProvisionAccountRequest;
use App\Models\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProvisionAccountController extends Controller
{
    public function create(Request $request, ManageRoleAccess $access): Response
    {
        $actor = $request->user();

        return Inertia::render('account-provision/create', [
            'copy' => __('account-provision'),
            'csrfToken' => csrf_token(),
            'roles' => Role::query()->where('code', '<>', 'super-admin')->orderBy('name')->get()
                ->filter(fn (Role $role) => $access->canDelegateRole($actor, $role))
                ->map(fn (Role $role) => ['id' => $role->getKey(), 'name' => $role->name])->values(),
        ]);
    }

    public function store(ProvisionAccountRequest $request, ProvisionAccount $provisioner): JsonResponse
    {
        $data = $request->validated();
        $role = Role::query()->whereKey($data['role_id'])->firstOrFail();
        $password = $provisioner->execute($request->user(), $role, [
            'name' => $data['name'],
            'email' => $data['email'] ?? null,
            'mobile' => $data['mobile'] ?? null,
            'member_number' => $data['member_number'] ?? null,
        ]);

        return response()->json(['temporaryPassword' => $password], 201)->header('Cache-Control', 'no-store');
    }
}
