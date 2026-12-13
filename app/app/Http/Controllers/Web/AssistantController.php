<?php

namespace App\Http\Controllers\Web;

use App\Ai\Agents\Assistant;
use App\Ai\Tools\CreatePostsWithConfirmation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Assistant\SendAssistantMessageRequest;
use App\Http\Resources\AccountResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Ai\Responses\StreamableAgentResponse;
use Laravel\Ai\Vercel\Vercel;

class AssistantController extends Controller
{
    /**
     * The page is always there. Without an API key it says the assistant is
     * not set up, so a self-hoster finds out the feature exists and what
     * turns it on.
     */
    public function show(Request $request): Response
    {
        $space = $request->attributes->get('space');

        return Inertia::render('assistant', [
            'enabled' => Assistant::enabled(),
            // So a post waiting for confirmation can name its accounts.
            'accounts' => AccountResource::collection($space?->accounts()->get() ?? []),
            'timezone' => $space?->timezone ?? 'UTC',
            // So the card can say when a post is headed for another space.
            'space_id' => $space?->id,
        ]);
    }

    /**
     * Answer the newest turn of a `useChat` conversation as a stream.
     *
     * The turn is either a new message from the person or their answer to a
     * post that was waiting for confirmation: the SDK reads which from the
     * conversation, and for an answer it runs or drops the waiting tool call
     * before the model continues.
     */
    public function store(SendAssistantMessageRequest $request): StreamableAgentResponse
    {
        abort_unless(Assistant::enabled(), 503, 'The assistant is not set up on this server.');

        $messages = array_map($this->prepare(...), $request->input('messages'));

        $chat = Vercel::chat($this->settleUnanswered($messages, $request->user()->id));

        abort_if($chat->decisions() === null && blank($chat->message()?->content), 422, 'Write a message first.');

        return (new Assistant($request->user(), $request->attributes->get('space')))
            ->withMessages($chat->history())
            ->stream($chat)
            ->usingProtocol($chat->protocol());
    }

    /**
     * Close every confirmation the person has moved on from.
     *
     * When the newest message is one the person typed, a post still waiting
     * for confirmation further up is no longer the question: left open, the
     * SDK would answer it instead and drop what they typed. Each is closed as
     * what it really was. One this server already ran, whose result was lost
     * on the way back, is told to the model as done. Any other was never run.
     *
     * @param  list<array<string, mixed>>  $messages
     * @return list<array<string, mixed>>
     */
    private function settleUnanswered(array $messages, int $userId): array
    {
        if (($messages[array_key_last($messages)]['role'] ?? null) !== 'user') {
            return $messages;
        }

        foreach ($messages as &$message) {
            foreach ($message['parts'] as &$part) {
                if (! in_array($part['state'] ?? null, ['approval-requested', 'approval-responded'], true)) {
                    continue;
                }

                unset($part['approval']);

                $ran = isset($part['toolCallId'])
                    && Cache::has(CreatePostsWithConfirmation::ranKey($userId, $part['toolCallId']));

                $part['state'] = $ran ? 'output-available' : 'output-denied';

                if ($ran) {
                    $part['output'] = 'This was carried out, but the result did not reach the person. Look the posts up to see it.';
                }
            }
        }

        return $messages;
    }

    /**
     * Reduce a message from the browser to what the model may be given.
     *
     * Only text and tool parts are kept. A file part would have the SDK
     * fetch whatever URL the browser named, so an attachment travels as
     * metadata instead and reaches the model as the URL it has to hand to
     * the post tool. The model cannot open an upload anyway.
     *
     * @param  array<string, mixed>  $message
     * @return array<string, mixed>
     */
    private function prepare(array $message): array
    {
        $parts = array_values(array_filter(
            $message['parts'] ?? [],
            fn (array $part): bool => $part['type'] === 'text' || str_starts_with($part['type'], 'tool-'),
        ));

        $media = $message['role'] === 'user' ? ($message['metadata']['media'] ?? []) : [];

        if ($media !== []) {
            $lines = array_map(fn (array $item): string => "- {$item['type']}: {$item['url']}", $media);

            $parts[] = ['type' => 'text', 'text' => "Attached media:\n".implode("\n", $lines)];
        }

        return ['id' => $message['id'] ?? null, 'role' => $message['role'], 'parts' => $parts];
    }
}
