<?php

namespace App\Http\Controllers\Settings;

use App\Actions\ManageMemberAccount;
use App\Enums\AccountAccessAction;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class MemberAccountAccessController extends Controller
{
    public function index(Request $request): Response
    {
        $accounts = User::query()
            ->whereKeyNot($request->user()->id)
            ->has('roles', '=', 1)
            ->whereHas('roles', fn ($query) => $query->where('roles.code', 'member'))
            ->orderBy('id')
            ->paginate(20)
            ->through(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'memberNumber' => $user->member_number,
                'suspended' => $user->isSuspended(),
                'actionUrl' => route('member-account-access.update', $user),
            ]);

        return Inertia::render('member-account-access/index', [
            'accounts' => $accounts,
            'csrfToken' => csrf_token(),
            'copy' => __('account-access'),
        ]);
    }

    public function update(Request $request, User $user, ManageMemberAccount $manageAccount): JsonResponse
    {
        $request->validate([
            'action' => ['required', Rule::enum(AccountAccessAction::class)],
            'identity_verified' => ['exclude_if:action,suspend', 'accepted'],
        ]);

        $action = $request->enum('action', AccountAccessAction::class);
        abort_if($action === null, 422);

        $password = $manageAccount->execute($request->user(), $user, $action);

        return response()->json(['temporaryPassword' => $password])
            ->header('Cache-Control', 'no-store');
    }
}
