<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\LoginHistory;
use App\Models\Society;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AccountPreferencesController extends Controller
{
    public function edit(Request $request): Response
    {
        $history = $request->user()->loginHistory()->latest('id')->paginate(20)->through(
            fn (LoginHistory $entry) => [
                'id' => $entry->getKey(),
                'occurredAt' => $entry->occurred_at->toIso8601String(),
                'network' => $entry->network,
                'viaRemember' => $entry->via_remember,
            ],
        );

        return Inertia::render('settings/account-preferences', [
            'copy' => __('account-preferences'),
            'history' => $history,
            'requirePasswordReconfirmation' => (bool) $request->user()->require_password_reconfirmation,
            'locale' => app()->getLocale(),
            'dateStyle' => Society::query()->where('code', 'kalinagar')->value('date_style') ?? 'medium',
            'csrfToken' => csrf_token(),
        ]);
    }

    public function updatePasswordConfirmation(Request $request): RedirectResponse
    {
        $request->validate(['require_reconfirmation' => ['required', 'boolean']]);
        $enabled = $request->boolean('require_reconfirmation');
        $request->user()->forceFill(['require_password_reconfirmation' => $enabled])->save();

        if ($enabled) {
            $request->session()->forget('auth.password_confirmed_at');
        }

        return to_route('account-preferences.edit');
    }

    public function updateLocale(Request $request, string $locale): RedirectResponse
    {
        $user = $request->user();
        if ($user instanceof User) {
            $user->locale = $locale;
            $user->save();
        }

        $destination = route($request->routeIs('locale.update') ? 'home' : 'account-preferences.edit');
        $referrer = $request->headers->get('referer');
        if ($request->boolean('stay_on_page')
            && is_string($referrer)
            && str_starts_with($referrer, $request->getSchemeAndHttpHost().'/')) {
            $destination = $referrer;
        }

        return redirect()->to($destination)
            ->withCookie(cookie('locale', $locale, 60 * 24 * 365));
    }
}
