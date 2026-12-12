<?php

namespace App\Http\Controllers\Backoffice;

use App\Features\Flags;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response;

class FlagController extends Controller
{
    public function index(): Response
    {
        return inertia('backoffice/flags', [
            'flags' => Flags::overview(),
        ]);
    }

    /**
     * Turn a flag on or off for everyone.
     */
    public function update(Request $request, string $flag): RedirectResponse
    {
        $class = Flags::find($flag) ?? abort(404);
        $on = $request->validate(['enabled' => ['required', 'boolean']])['enabled'];

        Flags::setForEveryone($class, (bool) $on);
        $label = $class::LABEL;

        return back()->with('success', $on
            ? "{$label} is now on for everyone."
            : "{$label} is now off for everyone.");
    }

    /**
     * Turn a flag on or off for one person.
     */
    public function updateForUser(Request $request, User $user, string $flag): RedirectResponse
    {
        $class = Flags::find($flag) ?? abort(404);
        $on = $request->validate(['enabled' => ['required', 'boolean']])['enabled'];

        Flags::setForPerson($class, $user, (bool) $on);
        $label = $class::LABEL;

        return back()->with('success', $on
            ? "{$label} turned on for {$user->name}."
            : "{$label} turned off for {$user->name}.");
    }
}
