<?php

namespace App\Http\Controllers\Web;

use App\Enums\MediaUploadSessionStatus;
use App\Http\Controllers\Controller;
use App\Models\MediaUploadSession;
use App\Services\Media\MediaLimits;
use App\Services\Media\MediaSigner;
use App\Services\Media\UploadKey;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Response;

class MediaUploadSessionController extends Controller
{
    public function show(MediaUploadSession $session): Response
    {
        return inertia('uploads/show', [
            'session' => [
                'token' => $session->id,
                'status' => $session->status->value,
                'is_pending' => $session->isPending(),
                'is_expired' => $session->isExpired(),
                'expires_at' => $session->expires_at->toIso8601String(),
                'items' => $session->items,
            ],
        ]);
    }

    public function sign(Request $request, MediaUploadSession $session, MediaSigner $signer): JsonResponse
    {
        $this->ensurePending($session);

        $data = $request->validate([
            'mime' => ['required', 'string', Rule::in((array) config('media.limits.mimes'))],
            /** Optional and taken on trust; the object is measured again on ingest. */
            'size' => ['nullable', 'integer', 'min:1'],
        ]);

        $violation = app(MediaLimits::class)->uploadViolation($data['size'] ?? null, $data['mime']);

        if ($violation !== null) {
            throw ValidationException::withMessages(['size' => $violation]);
        }

        return response()->json($signer->sign($session->user, $data['mime']));
    }

    public function append(Request $request, MediaUploadSession $session): JsonResponse
    {
        $this->ensurePending($session);

        $data = $request->validate([
            'url' => ['required', 'string'],
            'type' => ['required', 'in:image,video'],
            'name' => ['nullable', 'string', 'max:255'],
        ]);

        $path = $this->uploadPath($data['url']);

        if ($path === null || ! UploadKey::belongsTo($path, $session->user_id)) {
            throw ValidationException::withMessages(['url' => 'URL does not belong to this session.']);
        }

        $items = $session->items;
        $item = ['url' => $data['url'], 'type' => $data['type']];

        if (($data['name'] ?? '') !== '') {
            $item['name'] = $data['name'];
        }

        $items[] = $item;

        $session->update(['items' => $items]);

        return response()->json(['items' => $session->items]);
    }

    public function remove(Request $request, MediaUploadSession $session): JsonResponse
    {
        $this->ensurePending($session);

        $data = $request->validate([
            'url' => ['required', 'string'],
        ]);

        $items = $session->items;
        $matched = false;
        $items = array_values(array_filter($items, function (array $item) use ($data, &$matched): bool {
            if (($item['url'] ?? null) === $data['url']) {
                $matched = true;

                return false;
            }

            return true;
        }));

        if (! $matched) {
            throw ValidationException::withMessages(['url' => 'URL is not part of this session.']);
        }

        $path = $this->uploadPath($data['url']);

        if ($path !== null && UploadKey::belongsTo($path, $session->user_id)) {
            Storage::disk('s3')->delete($path);
        }

        $session->update(['items' => $items]);

        return response()->json(['items' => $session->items]);
    }

    public function complete(MediaUploadSession $session): JsonResponse
    {
        $this->ensurePending($session);

        $session->update([
            'status' => MediaUploadSessionStatus::Completed,
            'completed_at' => now(),
        ]);

        return response()->json(['status' => $session->status->value]);
    }

    /**
     * The bucket key behind an upload URL, or null when the URL is not on the bucket.
     */
    private function uploadPath(string $url): ?string
    {
        $base = rtrim((string) Storage::disk('s3')->url(''), '/');

        if ($base === '' || ! str_starts_with($url, $base.'/')) {
            return null;
        }

        return substr($url, strlen($base) + 1);
    }

    private function ensurePending(MediaUploadSession $session): void
    {
        if (! $session->isPending()) {
            abort(410, 'Upload session is no longer accepting changes.');
        }
    }
}
