<?php

namespace App\Services\Publishing;

use App\Models\Account;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;

class PinterestBoards
{
    /**
     * The boards a Pinterest account can pin to, asked of Pinterest each time.
     *
     * @return Collection<int, array{id: string, name: string, description: ?string, image: ?string}>
     *
     * @throws \Illuminate\Http\Client\RequestException
     */
    public function for(Account $account): Collection
    {
        $session = json_decode($account->session, true);

        $response = Http::withToken($session['access_token'])
            ->get('https://api.pinterest.com/v5/boards')
            ->throw()
            ->json();

        return collect($response['items'] ?? [])->map(fn (array $board) => [
            'id' => $board['id'],
            'name' => $board['name'],
            'description' => $board['description'] ?? null,
            'image' => $board['media']['image_cover_url'] ?? null,
        ]);
    }
}
