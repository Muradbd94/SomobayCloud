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
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['active', 'suspended'])],
        ]);
        $search = trim($filters['q'] ?? '');
        $status = $filters['status'] ?? '';
        $prefix = strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        $accounts = User::query()
            ->whereKeyNot($request->user()->id)
            ->has('roles', '=', 1)
            ->whereHas('roles', fn ($query) => $query->where('roles.code', 'member'))
            ->when($search !== '', fn ($query) => $query->where(fn ($match) => $match
                ->whereRaw("name LIKE ? ESCAPE '!'", [$prefix])
                ->orWhereRaw("member_number LIKE ? ESCAPE '!'", [$prefix])))
            ->when($status === 'active', fn ($query) => $query->whereNull('suspended_at'))
            ->when($status === 'suspended', fn ($query) => $query->whereNotNull('suspended_at'))
            ->orderBy('id')
            ->simplePaginate(20, ['id', 'name', 'member_number', 'suspended_at'])
            ->appends(['q' => $search, 'status' => $status])
            ->through(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'memberNumber' => $user->member_number,
                'suspended' => $user->isSuspended(),
                'actionUrl' => route('member-account-access.update', $user),
            ]);

        return Inertia::render('member-account-access/index', [
            'accounts' => $accounts,
            'search' => $search,
            'status' => $status,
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
