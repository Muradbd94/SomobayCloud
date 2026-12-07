<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\PasswordUpdateRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class FirstPasswordController extends Controller
{
    public function edit(Request $request): RedirectResponse|Response
    {
        if (! $request->user()->must_change_password) {
            return to_route('dashboard');
        }

        return Inertia::render('auth/first-password', [
            'copy' => __('first-password'),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    public function update(PasswordUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->must_change_password) {
            DB::transaction(function () use ($request, $user): void {
                $lockedUser = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
                if (! $lockedUser->must_change_password
                    || ! Hash::check($request->string('current_password')->toString(), $lockedUser->password)) {
                    throw ValidationException::withMessages(['current_password' => __('auth.password')]);
                }

                $lockedUser->replacePassword($request->string('password')->toString());
            });
            $user->refresh();
            $request->session()->forget('auth.password_confirmed_at');
            $request->session()->regenerate(true);
        }

        return to_route('dashboard');
    }
}
