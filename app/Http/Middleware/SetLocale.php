<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;

/**
 * Sets the interface language: the logged-in user's choice, else the browser
 * language, else the default locale. Only languages in config('app.locales')
 * are used.
 */
class SetLocale
{
    public function handle(Request $request, Closure $next)
    {
        $offered = array_keys(config('app.locales', []));
        $saved = $request->user()?->locale;

        if (in_array($saved, $offered, true)) {
            App::setLocale($saved);
        } elseif ($offered !== []) {
            $browser = $request->getPreferredLanguage($offered);
            App::setLocale(in_array($browser, $offered, true) ? $browser : config('app.locale'));
        }

        return $next($request);
    }
}
