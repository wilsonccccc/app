<?php

namespace App\Http\Controllers\Api;

use App\Enums\BioBlockType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Bio\StoreBioBlockRequest;
use App\Http\Requests\Bio\UpdateBioBlockRequest;
use App\Http\Resources\BioBlockResource;
use App\Models\BioBlock;
use App\Models\Space;
use App\Traits\RespondsToInertia;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class BioBlockController extends Controller
{
    use RespondsToInertia;

    /**
     * List bio blocks.
     */
    public function index(Space $space): AnonymousResourceCollection
    {
        Gate::authorize('editPosts', $space);

        $bioPage = $space->bioPage;

        if (! $bioPage) {
            return BioBlockResource::collection(collect());
        }

        return BioBlockResource::collection(
            $bioPage->blocks()->get()
        );
    }

    /**
     * Create a bio block.
     */
    public function store(StoreBioBlockRequest $request, Space $space): JsonResponse|RedirectResponse
    {
        Gate::authorize('editPosts', $space);

        $bioPage = $space->bioPage;

        abort_unless($bioPage, 404);

        $maxOrder = $bioPage->blocks()->max('sort_order') ?? -1;

        $block = $bioPage->blocks()->create([
            ...$request->validated(),
            'sort_order' => $maxOrder + 1,
        ]);

        return $this->inertiaOr(
            $request,
            fn () => redirect()->back(),
            fn () => (new BioBlockResource($block))->response()->setStatusCode(201),
        );
    }

    /**
     * Update a bio block.
     */
    public function update(UpdateBioBlockRequest $request, Space $space, BioBlock $block): BioBlockResource|RedirectResponse
    {
        Gate::authorize('update', $block);

        $previousImagePath = $this->imagePath($block);

        $block->update($request->validated());

        if ($previousImagePath && $previousImagePath !== $this->imagePath($block)) {
            Storage::disk('s3')->delete($previousImagePath);
        }

        return $this->inertiaOr(
            $request,
            fn () => redirect()->back(),
            fn () => new BioBlockResource($block->fresh()),
        );
    }

    /**
     * Delete a bio block.
     */
    public function destroy(Request $request, Space $space, BioBlock $block): Response|RedirectResponse
    {
        Gate::authorize('delete', $block);

        if ($imagePath = $this->imagePath($block)) {
            Storage::disk('s3')->delete($imagePath);
        }

        $block->delete();

        return $this->inertiaOr(
            $request,
            fn () => redirect()->back(),
            fn () => response()->noContent(),
        );
    }

    /**
     * Reorder the bio page's content blocks.
     *
     * Writes each block's sort_order to match its position in the given
     * id list. Ids that do not belong to the space's bio page are ignored.
     */
    public function reorder(Request $request, Space $space): RedirectResponse|Response
    {
        Gate::authorize('editPosts', $space);

        $validated = $request->validate([
            'blocks' => ['required', 'array'],
            'blocks.*' => ['integer'],
        ]);

        $bioPage = $space->bioPage;

        abort_unless($bioPage, 404);

        $blocks = $bioPage->blocks()
            ->whereIn('id', $validated['blocks'])
            ->get()
            ->keyBy('id');

        foreach ($validated['blocks'] as $index => $id) {
            $blocks->get($id)?->update(['sort_order' => $index]);
        }

        return $this->inertiaOr(
            $request,
            fn () => redirect()->back(),
            fn () => response()->noContent(),
        );
    }

    private function imagePath(BioBlock $block): ?string
    {
        if ($block->type !== BioBlockType::Image) {
            return null;
        }

        return $block->content['path'] ?? null;
    }
}
