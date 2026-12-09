<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Webhooks\StoreWebhookRequest;
use App\Http\Requests\Webhooks\UpdateWebhookRequest;
use App\Http\Resources\WebhookResource;
use App\Models\Space;
use App\Models\Webhook;
use App\Traits\RespondsToInertia;
use Dedoc\Scramble\Attributes\Response as ResponseShape;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class WebhookController extends Controller
{
    use RespondsToInertia;

    /**
     * List webhooks.
     */
    public function index(Space $space): AnonymousResourceCollection
    {
        Gate::authorize('manageSettings', $space);

        return WebhookResource::collection($space->webhooks);
    }

    /**
     * Create a webhook.
     *
     * The response carries the generated signing secret alongside the webhook,
     * as a sibling of `data`. It is shown once and never returned by any other
     * endpoint — store it, or use the rotate endpoint to mint a replacement.
     */
    // Declared by hand because Scramble cannot see what `->additional()` adds.
    // This note stays out of the docblock because that text ships as the
    // endpoint's public description.
    #[ResponseShape(status: 201, type: 'array{data: WebhookResource, secret: string}')]
    public function store(StoreWebhookRequest $request, Space $space): JsonResponse|RedirectResponse
    {
        Gate::authorize('manageSettings', $space);

        $secret = Webhook::freshSecret();

        $webhook = $space->webhooks()->create([
            ...$request->validated(),
            'secret' => $secret,
            'is_active' => true,
        ]);

        return $this->inertiaOr(
            $request,
            fn () => redirect()->back()->with('new_webhook_secret', $secret),
            fn () => (new WebhookResource($webhook))
                ->additional(['secret' => $secret])
                ->response()
                ->setStatusCode(201),
        );
    }

    /**
     * Update a webhook.
     */
    public function update(UpdateWebhookRequest $request, Space $space, Webhook $webhook): WebhookResource|RedirectResponse
    {
        Gate::authorize('update', $webhook);

        $webhook->update($request->validated());

        return $this->inertiaOr(
            $request,
            fn () => redirect()->back(),
            fn () => new WebhookResource($webhook),
        );
    }

    /**
     * Rotate a webhook's signing secret.
     *
     * The only way back from a lost secret, since it is revealed once at
     * creation. Deliveries are signed with the new secret from the next event
     * onward, so a subscriber that verifies signatures should be updated first
     * — there is no grace period where both secrets are accepted.
     */
    #[ResponseShape(type: 'array{data: WebhookResource, secret: string}')]
    public function rotate(Request $request, Space $space, Webhook $webhook): JsonResponse|RedirectResponse
    {
        Gate::authorize('update', $webhook);

        $secret = Webhook::freshSecret();

        $webhook->update(['secret' => $secret]);

        return $this->inertiaOr(
            $request,
            fn () => redirect()->back()->with('new_webhook_secret', $secret),
            fn () => (new WebhookResource($webhook))
                ->additional(['secret' => $secret])
                ->response(),
        );
    }

    /**
     * Delete a webhook.
     */
    public function destroy(Request $request, Space $space, Webhook $webhook): Response|RedirectResponse
    {
        Gate::authorize('delete', $webhook);

        $webhook->delete();

        return $this->inertiaOr(
            $request,
            fn () => redirect()->back(),
            fn () => response()->noContent(),
        );
    }
}
