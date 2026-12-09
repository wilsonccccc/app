<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\View\View;

class CliAuthController extends Controller
{
    /**
     * Seconds a one-time authorization code remains exchangeable.
     */
    private const CODE_TTL_SECONDS = 120;

    private const CACHE_PREFIX = 'cli-auth:';

    /**
     * Show the consent screen for a CLI loopback authorization request.
     */
    public function authorize(Request $request): View
    {
        $params = $this->validatedRequest($request);

        return view('auth.cli-authorize', [
            'clientName' => $params['name'],
            'redirectUri' => $params['redirect_uri'],
            'state' => $params['state'],
            'codeChallenge' => $params['code_challenge'],
        ]);
    }

    /**
     * Mint a token on approval (or bounce back an error on denial) and redirect
     * to the CLI's loopback callback with a one-time exchange code.
     */
    public function approve(Request $request): RedirectResponse
    {
        $params = $this->validatedRequest($request);

        if ($request->input('decision') !== 'approve') {
            return redirect()->away($this->callbackUrl($params['redirect_uri'], [
                'error' => 'access_denied',
                'state' => $params['state'],
            ]));
        }

        $token = $request->user()->createToken($params['name'])->plainTextToken;

        $code = Str::random(64);
        Cache::put(self::CACHE_PREFIX.hash('sha256', $code), [
            'token' => $token,
            'code_challenge' => $params['code_challenge'],
        ], self::CODE_TTL_SECONDS);

        return redirect()->away($this->callbackUrl($params['redirect_uri'], [
            'code' => $code,
            'state' => $params['state'],
        ]));
    }

    /**
     * Exchange a one-time code + PKCE verifier for the plaintext API token.
     * Unauthenticated by design — the code and verifier are the credentials.
     */
    public function token(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string'],
            'code_verifier' => ['required', 'string', 'min:43', 'max:128'],
        ]);

        $entry = Cache::pull(self::CACHE_PREFIX.hash('sha256', $validated['code']));

        if (! $entry) {
            abort(400, 'Invalid or expired authorization code.');
        }

        if (! hash_equals($entry['code_challenge'], $this->challengeFor($validated['code_verifier']))) {
            abort(400, 'Code verifier does not match the challenge.');
        }

        return response()->json(['token' => $entry['token']]);
    }

    /**
     * Validate the shared authorization params and enforce a loopback redirect.
     *
     * @return array{redirect_uri: string, state: string, code_challenge: string, name: string}
     */
    private function validatedRequest(Request $request): array
    {
        $validated = $request->validate([
            'redirect_uri' => ['required', 'string', 'url'],
            'state' => ['required', 'string', 'max:255'],
            'code_challenge' => ['required', 'string', 'max:255'],
            'name' => ['nullable', 'string', 'max:255'],
        ]);

        if (! $this->isLoopback($validated['redirect_uri'])) {
            abort(400, 'redirect_uri must be an http loopback address.');
        }

        $validated['name'] = $validated['name'] ?? 'CLI';

        return $validated;
    }

    /**
     * A redirect target is only trusted when it is plain http on a loopback host,
     * so a minted code can never be handed to a remote origin.
     */
    private function isLoopback(string $url): bool
    {
        $parts = parse_url($url);

        if (($parts['scheme'] ?? null) !== 'http') {
            return false;
        }

        return in_array($parts['host'] ?? '', ['127.0.0.1', 'localhost', '[::1]'], true);
    }

    /**
     * @param  array<string, string|null>  $params
     */
    private function callbackUrl(string $redirectUri, array $params): string
    {
        $query = http_build_query(array_filter($params, fn ($value) => $value !== null));
        $separator = str_contains($redirectUri, '?') ? '&' : '?';

        return $redirectUri.$separator.$query;
    }

    /**
     * Derive the S256 PKCE challenge (base64url, unpadded) from a verifier.
     */
    private function challengeFor(string $verifier): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    }
}
