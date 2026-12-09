<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Shortcuts for working on the app locally, run from the dev command menu
 * (⌘K). Each one 404s outside the local environment, so production never
 * has them.
 */
class DevToolsController extends Controller
{
    public function resetProductTour(Request $request): RedirectResponse
    {
        abort_unless(app()->environment('local'), 404);

        $request->user()->resetProductTour();

        return back(fallback: route('posts'));
    }
}
