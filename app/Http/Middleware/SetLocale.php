<?php

namespace App\Http\Middleware;

use App\Models\Society;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $locale = ($user instanceof User ? $user->locale : null) ?? $request->cookie('locale');
        $locale ??= Society::query()->where('code', 'kalinagar')->value('default_locale');
        $default = App::getLocale();

        App::setLocale(in_array($locale, ['bn', 'en'], true) ? $locale : $default);

        try {
            return $next($request);
        } finally {
            App::setLocale($default);
        }
    }
}
