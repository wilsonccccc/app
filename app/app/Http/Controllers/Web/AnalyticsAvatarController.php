<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AnalyticsAvatarController extends Controller
{
    /**
     * Stream the selected account's avatar through the app's own origin.
     *
     * The analytics share image must read the avatar bytes before Satori can
     * embed them. A normal browser image may display the public S3 URL, but a
     * cross-origin fetch is blocked when that bucket does not expose CORS
     * headers. Keeping this endpoint authenticated and space-scoped gives the
     * renderer a same-origin source without making the storage bucket broader.
     */
    public function __invoke(Request $request, int $account): StreamedResponse
    {
        $space = $request->attributes->get('space');
        Gate::authorize('view', $space);

        $account = $space->accounts()->findOrFail($account);
        $path = $account->getRawOriginal('avatar');

        abort_unless(is_string($path) && $path !== '', 404);
        abort_unless(Storage::disk('s3')->exists($path), 404);

        return Storage::disk('s3')->response($path, null, [
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
