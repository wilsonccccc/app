<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Response;

/**
 * Confirming an email address, which is what unlocks the free trial or, on
 * an install with billing off, the app.
 *
 * Verification gates only a new owner (FreeTrial::mustVerifyEmail()): the app
 * is not behind the `verified` middleware, so customers from before this
 * existed keep working unverified. Every way out of here goes back through the paywall, which is
 * the one place that decides what a verified account gets next.
 */
class EmailVerificationController extends Controller
{
    private const RESENDS_PER_WINDOW = 3;

    private const RESEND_WINDOW_SECONDS = 600;

    public function notice(Request $request): Response|RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->route('paywall');
        }

        return inertia('auth/verify-email', [
            'email' => $request->user()->email,
        ]);
    }

    /**
     * EmailVerificationRequest checks the signed link belongs to whoever is
     * signed in, so a link opened in someone else's session is refused.
     */
    public function verify(EmailVerificationRequest $request): RedirectResponse
    {
        $request->fulfill();

        return redirect()->route('paywall');
    }

    /**
     * Another copy of the link, a few per account per window. The address is
     * unproven until confirmed, which is the point of this flow, so without a
     * per-account cap anyone could sign up as someone else and flood them.
     */
    public function send(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return redirect()->route('paywall');
        }

        $key = "email-verification-resend:{$user->id}";

        if (RateLimiter::tooManyAttempts($key, self::RESENDS_PER_WINDOW)) {
            return back()->with('error', 'We just sent you a link. Please give it a few minutes before asking again.');
        }

        RateLimiter::hit($key, self::RESEND_WINDOW_SECONDS);
        $user->sendEmailVerificationNotification();

        return back()->with('success', 'We sent you a new link.');
    }
}
