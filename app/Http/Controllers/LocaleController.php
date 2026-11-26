<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LocaleController extends Controller
{
    /**
     * Saves the interface language on the user's account.
     */
    public function update(Request $request)
    {
        $validated = $request->validate([
            'locale' => ['required', 'string', Rule::in(array_keys(config('app.locales', [])))],
        ]);

        $request->user()->forceFill(['locale' => $validated['locale']])->save();

        // Back to the page the switch was on, but only on this site: the Referer can name any URL
        $previous = url()->previous();

        return redirect()->to(parse_url($previous, PHP_URL_HOST) === $request->getHost() ? $previous : url('/'));
    }
}
