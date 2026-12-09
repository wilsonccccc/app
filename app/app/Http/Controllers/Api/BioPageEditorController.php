<?php

namespace App\Http\Controllers\Api;

use App\Enums\BioTheme;
use App\Http\Controllers\Controller;
use App\Http\Requests\Bio\StoreBioPageRequest;
use App\Http\Requests\Bio\UpdateBioPageRequest;
use App\Http\Resources\BioPageResource;
use App\Models\Account;
use App\Models\BioPage;
use App\Models\Space;
use App\Services\ImageOptimizer;
use App\Traits\RespondsToInertia;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class BioPageEditorController extends Controller
{
    use RespondsToInertia;

    /**
     * Get the bio page.
     */
    public function show(Space $space): BioPageResource|JsonResponse
    {
        Gate::authorize('editPosts', $space);

        $bioPage = $space->bioPage;

        if (! $bioPage) {
            return response()->json(null);
        }

        return new BioPageResource($bioPage);
    }

    /**
     * Create the bio page.
     *
     * Seeds a social icons block from the space's connected accounts.
     */
    public function store(StoreBioPageRequest $request, Space $space): JsonResponse|RedirectResponse
    {
        Gate::authorize('create', [BioPage::class, $space]);

        $validated = $request->validated();
        $validated['settings'] = BioTheme::from($validated['theme'])->settings();

        $bioPage = $space->bioPage()->create($validated);

        /** Accounts whose platform gives us no addressable profile are skipped. */
        $links = $space->accounts()
            ->where('is_active', true)
            ->get()
            ->filter(fn (Account $account) => $account->profile_url !== null)
            ->map(fn (Account $account) => [
                'platform' => $account->social,
                'url' => $account->profile_url,
                'account_id' => $account->id,
            ])->values()->all();

        if ($links !== []) {
            $bioPage->blocks()->create([
                'type' => 'social_icons',
                'content' => ['links' => $links],
                'sort_order' => 0,
                'is_visible' => true,
            ]);
        }

        return $this->inertiaOr(
            $request,
            fn () => redirect()->back(),
            fn () => (new BioPageResource($bioPage))->response()->setStatusCode(201),
        );
    }

    /**
     * Update the bio page.
     */
    public function update(UpdateBioPageRequest $request, Space $space): BioPageResource|RedirectResponse
    {
        $bioPage = $space->bioPage;

        abort_unless($bioPage, 404);

        Gate::authorize('update', $bioPage);

        $validated = $request->validated();

        if (array_key_exists('theme', $validated)) {
            $validated['settings'] = BioTheme::from($validated['theme'])->settings();
        }

        $bioPage->update($validated);

        return $this->inertiaOr(
            $request,
            fn () => redirect()->back(),
            fn () => new BioPageResource($bioPage->fresh()),
        );
    }

    /**
     * Upload a bio page avatar.
     */
    public function uploadAvatar(Request $request, Space $space): JsonResponse|RedirectResponse
    {
        $bioPage = $space->bioPage;

        abort_unless($bioPage, 404);

        Gate::authorize('update', $bioPage);

        $request->validate([
            'file' => ['required', 'image', 'max:5120'],
        ]);

        $optimized = app(ImageOptimizer::class)->optimize(
            $request->file('file')->get()
        );

        $path = 'avatars/'.Str::uuid().'.jpg';
        Storage::disk('s3')->put($path, $optimized['encoded']->toString());

        if ($bioPage->avatar) {
            Storage::disk('s3')->delete($bioPage->avatar);
        }

        $bioPage->update(['avatar' => $path]);

        return $this->inertiaOr(
            $request,
            fn () => redirect()->back(),
            fn () => response()->json(['avatar' => $bioPage->fresh()->avatar_url]),
        );
    }

    /**
     * Upload an image for a bio image block.
     */
    public function uploadImage(Request $request, Space $space): JsonResponse
    {
        $bioPage = $space->bioPage;

        abort_unless($bioPage, 404);

        Gate::authorize('update', $bioPage);

        $request->validate([
            'file' => ['required', 'image', 'max:10240'],
        ]);

        $optimized = app(ImageOptimizer::class)->optimize(
            $request->file('file')->get()
        );

        $path = 'bio-blocks/'.$space->id.'/'.Str::uuid().'.jpg';
        Storage::disk('s3')->put($path, $optimized['encoded']->toString());

        return response()->json([
            'path' => $path,
            'url' => Storage::disk('s3')->url($path),
        ]);
    }
}
