<?php

namespace App\Http\Controllers;

use App\Actions\ViewAs;
use App\Models\User;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

class ViewAsController extends Controller
{
    public function index(Request $request): Response
    {
        $actor = $request->user();
        $search = trim((string) $request->query('search', ''));
        $users = User::query()
            ->with('roles:id,name')
            ->withExists(['roles as can_view_as' => fn ($query) => $query->whereHas('permissions', fn ($permissions) => $permissions->where('permissions.code', ViewAs::PERMISSION))])
            ->when($search !== '', fn ($query) => $query->where(fn ($inner) => $inner->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")->orWhere('mobile', 'like', "%{$search}%")->orWhere('member_number', 'like', "%{$search}%")
                ->orWhereHas('roles', fn ($roles) => $roles->where('roles.name', 'like', "%{$search}%"))))
            ->orderBy('name')->paginate(20)->withQueryString()
            ->through(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'identifier' => $user->member_number ?? $user->mobile ?? $user->email,
                'roles' => $user->roles->pluck('name'),
                'eligible' => ! $user->is($actor) && ! $user->isSuspended() && ! $user->must_change_password && ! $user->can_view_as,
            ]);

        return Inertia::render('view-as/index', [
            'copy' => __('view-as'),
            'search' => $search,
            'users' => $users,
            'history' => DB::table('view_as_sessions as session')->join('users as target', 'target.id', '=', 'session.target_id')
                ->where('session.actor_id', $actor->id)->latest('session.id')->limit(10)
                ->get(['session.reason', 'session.started_at', 'session.ended_at', 'target.name'])
                ->map(fn (stdClass $row): array => ['target' => $row->name, 'reason' => $row->reason, 'started' => $row->started_at, 'ended' => $row->ended_at]),
            'actions' => DB::table('view_as_actions as action')->join('view_as_sessions as session', 'session.id', '=', 'action.view_as_session_id')
                ->join('users as target', 'target.id', '=', 'session.target_id')->where('session.actor_id', $actor->id)
                ->latest('action.id')->limit(20)->get(['action.*', 'target.name'])
                ->map(fn (stdClass $row): array => ['target' => $row->name, 'method' => $row->method, 'route' => $row->route ?? $row->path,
                    'status' => (int) $row->status, 'at' => $row->created_at]),
        ]);
    }

    public function start(Request $request, User $user, ViewAs $viewAs): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        try {
            $viewAs->start($request->session(), $request->user(), $user, $data['reason']);
        } catch (DomainException) {
            throw ValidationException::withMessages(['reason' => __('view-as.not_allowed')]);
        }

        return to_route('dashboard');
    }

    public function stop(Request $request, ViewAs $viewAs): RedirectResponse
    {
        $viewAs->stop($request->session());

        return to_route('view-as.index');
    }
}
