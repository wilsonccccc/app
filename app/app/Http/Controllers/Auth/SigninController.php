<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\SigninRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class SigninController extends Controller
{
    public function __invoke(SigninRequest $request): RedirectResponse
    {
        if (! Auth::attempt($request->validated())) {
            throw ValidationException::withMessages([
                'email' => __('auth.failed'),
            ]);
        }

        $request->session()->regenerate();

        /**
         * `intended` rather than a flat redirect, because signing in is not
         * always the point of arriving here. A guest sent to /signin by the
         * OAuth consent screen — someone adding the Zilfu connector to Claude
         * on a device they were not signed in on — has to land back on
         * /oauth/authorize to finish, and dropping them on the posts page
         * strands the connector with no way to say so. Nothing sets an
         * intended URL unless a guard redirect did, so every other sign-in is
         * unchanged.
         */
        return redirect()->intended(route('posts'));
    }
}
