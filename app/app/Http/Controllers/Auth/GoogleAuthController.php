<?php

namespace App\Http\Controllers\Auth;

use App\Actions\CaptureProductEvent;
use App\Actions\EnsurePersonalSpace;
use App\Actions\RevokeUserAccess;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Socialite\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;

class GoogleAuthController extends Controller
{
    public function redirect(): SymfonyRedirectResponse
    {
        return Socialite::driver('google')->redirect();
    }

    public function callback(Request $request, CaptureProductEvent $events, EnsurePersonalSpace $personalSpace, RevokeUserAccess $revokeAccess): RedirectResponse
    {
        $googleUser = Socialite::driver('google')->user();
        $providerEmail = $googleUser->getEmail();

        if (! is_string($providerEmail) || trim($providerEmail) === '') {
            return redirect()->route('login')
                ->with('error', 'Google did not provide an email address. Please try another sign-in method.');
        }

        /**
         * Google can return addresses it has not verified (non-Gmail accounts).
         * Such an address proves nothing, so it may neither claim an existing
         * account nor mint a verified one.
         */
        $emailVerified = data_get($googleUser->getRaw(), 'email_verified');

        if ($emailVerified !== null && filter_var($emailVerified, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) !== true) {
            return redirect()->route('login')
                ->with('error', 'Your Google email address is not verified. Please verify it with Google or use another sign-in method.');
        }

        $email = Str::lower($providerEmail);

        $user = User::where('google_id', $googleUser->getId())->first();

        if (! $user) {
            $user = User::where('email', $email)->first();

            if ($user) {
                /**
                 * Signup does not verify the address, so an unverified account
                 * may have been made by someone who does not own it. Google has
                 * now proven who does: the account is theirs, and every
                 * credential the creator set up goes.
                 */
                if (! $user->hasVerifiedEmail()) {
                    $revokeAccess->handle($user);
                }

                $user->update([
                    'google_id' => $googleUser->getId(),
                    'email_verified_at' => $user->email_verified_at ?? now(),
                ]);
            }
        }

        if (! $user) {
            $user = DB::transaction(function () use ($googleUser, $email, $personalSpace): User {
                $user = User::create([
                    'name' => Str::substr($googleUser->getName() ?? str($email)->before('@')->value(), 0, 255),
                    'email' => $email,
                    'google_id' => $googleUser->getId(),
                    'email_verified_at' => now(),
                    'onboarded_at' => now(),
                ]);

                $personalSpace->handle($user);

                return $user;
            });

            Auth::login($user);

            session()->regenerate();

            $events->handle($request, 'signed_up', ['method' => 'google']);

            return redirect()->route('paywall');
        }

        Auth::login($user);

        session()->regenerate();

        /**
         * Same reason as SigninController: a returning user who arrived from
         * the OAuth consent screen has to be handed back to it immediately. A
         * new account picks a plan first; the paywall resumes the intended
         * authorization request once the subscription is live.
         */
        return redirect()->intended('/posts');
    }
}
