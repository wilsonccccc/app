<?php

namespace App\Http\Controllers\Auth;

use App\Actions\CaptureProductEvent;
use App\Actions\EnsurePersonalSpace;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\SignupRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class SignupController extends Controller
{
    public function __invoke(SignupRequest $request, CaptureProductEvent $events, EnsurePersonalSpace $personalSpace): RedirectResponse
    {
        $user = DB::transaction(function () use ($request, $personalSpace): User {
            $user = User::create([
                'name' => $request->validated('name'),
                'email' => $request->validated('email'),
                'password' => $request->validated('password'),
                'onboarded_at' => now(),
            ]);

            $personalSpace->handle($user);

            return $user;
        });

        Auth::login($user);

        $request->session()->regenerate();

        $events->handle($request, 'signed_up', ['method' => 'email']);

        return redirect()->route('paywall');
    }
}
