<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\SharedReportRequest;
use App\Models\SharedReport;
use App\Models\Space;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * The agency's side of shared reports: mint a link, rotate it, delete it.
 *
 * Write-only. There is no page here — the links are listed by the share panel
 * on the analytics page, so every action redirects back to wherever it was
 * invoked from. The client's side is
 * {@see \App\Http\Controllers\Reports\PublicReportController}.
 */
class SharedReportController extends Controller
{
    public function store(SharedReportRequest $request): RedirectResponse
    {
        $space = $this->space($request);
        Gate::authorize('create', [SharedReport::class, $space]);

        $space->sharedReports()->create($request->payload());

        return redirect()->back()->with('success', 'Report link created.');
    }

    public function update(SharedReportRequest $request, SharedReport $sharedReport): RedirectResponse
    {
        Gate::authorize('update', $sharedReport);

        $sharedReport->update($request->payload());

        return redirect()->back()->with('success', 'Report updated.');
    }

    /**
     * Rotating the token is the only way to un-share a report that has already
     * been forwarded past the person it was sent to. Disabling it works too,
     * but takes the report down for everyone; rotating keeps it live for
     * whoever gets the new link.
     */
    public function rotate(Request $request, SharedReport $sharedReport): RedirectResponse
    {
        Gate::authorize('update', $sharedReport);

        $sharedReport->update(['token' => SharedReport::freshToken()]);

        return redirect()->back()->with('success', 'A new link was generated. The old one no longer works.');
    }

    public function destroy(Request $request, SharedReport $sharedReport): RedirectResponse
    {
        Gate::authorize('delete', $sharedReport);

        $sharedReport->delete();

        return redirect()->back()->with('success', 'Report link deleted.');
    }

    /**
     * The current space, or a 403 when there is not one.
     *
     * `ResolveCurrentSpace` sets the attribute to null for a user with no
     * accessible space — a brand-new account, or one whose only space was
     * deleted — so the policy arguments cannot be typed against it without
     * turning "you have no workspace" into a 500.
     */
    private function space(Request $request): Space
    {
        $space = $request->attributes->get('space');

        abort_unless($space instanceof Space, 403);

        return $space;
    }
}
