<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->cookie('locale');

        App::setLocale(in_array($locale, ['bn', 'en'], true) ? $locale : config()->string('app.locale'));

        return $next($request);
    }
}
