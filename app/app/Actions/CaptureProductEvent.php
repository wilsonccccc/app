<?php

namespace App\Actions;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Flashes a product-analytics event to the session so the browser forwards it
 * to PostHog on the next Inertia render (see app.tsx). Capturing client-side
 * keeps the consent model intact: PostHog runs cookieless until the visitor
 * grants analytics consent, so pre-consent events stay anonymous. Each event
 * carries a one-shot id the client uses to avoid double-capturing when cached
 * page props reappear on history navigation. No-op on stateless API requests.
 */
class CaptureProductEvent
{
    /**
     * @param  array<string, mixed>  $properties
     */
    public function handle(Request $request, string $name, array $properties = []): void
    {
        if (! $request->hasSession()) {
            return;
        }

        $events = $request->session()->get('ph_events', []);

        $events[] = [
            'id' => (string) Str::uuid(),
            'name' => $name,
            'properties' => $properties,
        ];

        $request->session()->flash('ph_events', $events);
    }
}
