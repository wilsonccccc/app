<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PersonalAccessToken;
use App\Traits\RespondsToInertia;
use Illuminate\Http\Request;

class ApiTokenController extends Controller
{
    use RespondsToInertia;

    /**
     * Create an API token.
     */
    public function store(Request $request): mixed
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $token = $request->user()->createToken($request->name);

        return $this->inertiaOr(
            $request,
            fn () => redirect()->back()->with('new_token', $token->plainTextToken),
            fn () => response()->json(['token' => $token->plainTextToken], 201),
        );
    }

    /**
     * Reveal your API key.
     *
     * Returns the key in full. Unlike the tokens you create by hand, the API
     * key can be read back at any time — this is the endpoint that reads it.
     */
    public function reveal(Request $request): mixed
    {
        $key = $request->user()->ensurePrimaryApiToken();

        return $this->inertiaOr(
            $request,
            fn () => redirect()->back()->with('new_token', $key->secret),
            fn () => response()->json($this->payload($key, reveal: true)),
        );
    }

    /**
     * Rotate your API key.
     *
     * Replaces the key with a new one and returns it. The previous key stops
     * working immediately, including the one that authenticated this request.
     */
    public function rotate(Request $request): mixed
    {
        $key = $request->user()->rotatePrimaryApiToken();

        return $this->inertiaOr(
            $request,
            fn () => redirect()->back()->with('new_token', $key->secret),
            fn () => response()->json($this->payload($key, reveal: true)),
        );
    }

    /**
     * Revoke an API token.
     *
     * The API key itself cannot be revoked this way — rotate it instead, so
     * the account is never left without one.
     */
    public function destroy(Request $request, string $tokenId): mixed
    {
        $token = $request->user()->tokens()->whereKey($tokenId)->first();

        if ($token?->is_primary) {
            abort(403, 'Rotate the API key instead of deleting it.');
        }

        $token?->delete();

        return $this->inertiaOr(
            $request,
            fn () => redirect()->back(),
            fn () => response()->noContent(),
        );
    }

    /**
     * @return array{id: int, name: string, masked: string|null, value: string|null, created_at: string|null, last_used_at: string|null}
     */
    private function payload(PersonalAccessToken $key, bool $reveal = false): array
    {
        return [
            'id' => $key->id,
            'name' => $key->name,
            'masked' => $key->maskedSecret(),
            'value' => $reveal ? $key->secret : null,
            'created_at' => $key->created_at?->toISOString(),
            'last_used_at' => $key->last_used_at?->toISOString(),
        ];
    }
}
