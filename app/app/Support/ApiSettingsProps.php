<?php

namespace App\Support;

use App\Models\User;

/**
 * The props behind the two developer screens — AI agents (MCP, CLI) and API
 * (REST, SDK, extra tokens) — each of which renders in two places: its own
 * page and the settings sheet. One payload serves all four, because the key
 * they are all signed with is one key.
 *
 * They only read. The key is minted when the account is created and backfilled
 * for accounts that predate it, so nothing here writes: a GET that provisions a
 * credential cannot be served from a read replica and is not safe to replay,
 * and this closure runs on any page carrying `?panel=settings&settings=api`.
 *
 * `apiKey` is nullable for the account those two paths somehow both missed —
 * one created without model events, say. Revealing or rotating mints it.
 */
class ApiSettingsProps
{
    /**
     * @return array{apiKey: array<string, mixed>|null, tokens: \Illuminate\Support\Collection<int, \App\Models\PersonalAccessToken>, mcpUrl: string, apiUrl: string}
     */
    public static function for(User $user): array
    {
        $key = $user->primaryApiToken();

        return [
            'apiKey' => $key === null ? null : [
                'id' => $key->id,
                'masked' => $key->maskedSecret(),
                'created_at' => $key->created_at,
                'last_used_at' => $key->last_used_at,
            ],
            /** Everything but the key: tokens created by hand or by `zilfu login`. */
            'tokens' => $user->tokens()
                ->where('is_primary', false)
                ->latest()
                ->get(['id', 'name', 'created_at', 'last_used_at']),
            'mcpUrl' => url('/mcp/social-media'),
            'apiUrl' => url('/api'),
        ];
    }
}
