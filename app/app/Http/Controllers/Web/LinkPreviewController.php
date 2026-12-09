<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\LinkPreview\LinkPreviewFetcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class LinkPreviewController extends Controller
{
    /**
     * Resolve the Open Graph card for a URL typed into the composer.
     *
     * A refused URL returns the same empty payload as one that simply has no
     * card: telling the two apart would let a caller use this endpoint to probe
     * which internal hosts exist.
     */
    public function __invoke(Request $request, LinkPreviewFetcher $fetcher): JsonResponse
    {
        $validated = $request->validate([
            'url' => ['required', 'string', 'url:http,https', 'max:2048'],
        ]);

        try {
            $preview = $fetcher->fetch($validated['url']);
        } catch (InvalidArgumentException) {
            $preview = null;
        }

        return response()->json(['preview' => $preview]);
    }
}
