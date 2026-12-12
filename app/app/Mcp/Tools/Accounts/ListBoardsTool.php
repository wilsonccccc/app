<?php

namespace App\Mcp\Tools\Accounts;

use App\Models\Space;
use App\Services\Publishing\PinterestBoards;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('List the boards of a Pinterest account. A Pinterest post needs the `id` of one of them as `metadata.board_id`.')]
class ListBoardsTool extends Tool
{
    /**
     * Handle the tool request.
     */
    public function handle(Request $request, PinterestBoards $boards): Response
    {
        $data = $request->validate(
            [
                'space_id' => ['required', 'integer', Rule::exists('spaces', 'id')->whereNull('deleted_at')],
                'account_id' => ['required', 'integer'],
            ],
            ['space_id.exists' => 'Space not found.'],
        );

        $space = Space::find($data['space_id']);

        if (! Gate::allows('editPosts', $space)) {
            return Response::error('You cannot edit posts in this space.');
        }

        $account = $space->accounts()->find($data['account_id']);

        if ($account === null) {
            return Response::error('Account not found in this space.');
        }

        // Asking Pinterest with another network's token would only come back
        // as an error that says nothing useful.
        if ($account->social !== 'pinterest') {
            return Response::error('Only Pinterest accounts have boards.');
        }

        if ($account->disconnected_at !== null) {
            return Response::error('Account is disconnected. Reconnect it in Zilfu first.');
        }

        try {
            return Response::text(json_encode(['data' => $boards->for($account)]));
        } catch (RequestException|ConnectionException) {
            return Response::error('Pinterest did not return the boards. Try again, or reconnect the account in Zilfu.');
        }
    }

    /**
     * Get the tool's input schema.
     *
     * @return array<string, JsonSchema>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'space_id' => $schema->integer()
                ->required()
                ->description('The ID of the space the account belongs to.'),
            'account_id' => $schema->integer()
                ->required()
                ->description('The ID of the Pinterest account.'),
        ];
    }
}
