<?php

namespace App\Ai\Agents;

use App\Ai\Tools\CreatePostsWithConfirmation;
use App\Mcp\Tools\Accounts\ListAccountsTool;
use App\Mcp\Tools\Analytics\GetAccountAnalyticsTool;
use App\Mcp\Tools\Analytics\ListAccountAnalyticsTool;
use App\Mcp\Tools\Analytics\ListAccountPostsTool;
use App\Mcp\Tools\Posts\GetPostTool;
use App\Mcp\Tools\Posts\ListPostsTool;
use App\Mcp\Tools\Slots\CreateSlotsTool;
use App\Mcp\Tools\Slots\DeleteSlotTool;
use App\Mcp\Tools\Slots\ListSlotsTool;
use App\Mcp\Tools\Spaces\ListSpacesTool;
use App\Models\Space;
use App\Models\User;
use Laravel\Ai\Attributes\MaxSteps;
use Laravel\Ai\Attributes\Timeout;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Promptable;

/**
 * The in-app chat assistant.
 *
 * It works through the MCP server's own tools, run in-process as the signed-in
 * person, so the chat can do exactly what an external MCP client can and
 * every permission, quota and approval rule is enforced by the same code.
 *
 * Nothing is stored: the browser holds the conversation, tool calls included,
 * and sends it back with each message.
 */
#[MaxSteps(12)]
#[Timeout(120)]
class Assistant implements Agent, HasTools
{
    use Promptable;

    /**
     * The MCP tools the chat offers. The upload-link pair is left out because
     * the chat has its own attach button, and ping and session are plumbing
     * for external clients.
     *
     * @var list<class-string>
     */
    private const TOOLS = [
        ListSpacesTool::class,
        ListAccountsTool::class,
        ListSlotsTool::class,
        CreateSlotsTool::class,
        DeleteSlotTool::class,
        ListPostsTool::class,
        GetPostTool::class,
        CreatePostsWithConfirmation::class,
        ListAccountAnalyticsTool::class,
        GetAccountAnalyticsTool::class,
        ListAccountPostsTool::class,
    ];

    public function __construct(
        private User $user,
        private ?Space $space = null,
    ) {}

    /**
     * Whether the server has an API key for the configured provider. An empty
     * string counts as unset, so a blank line in the environment leaves the
     * assistant off (the same rule as OAuthManager::isEnabled).
     */
    public static function enabled(): bool
    {
        return filled(config('ai.providers.'.config('ai.default').'.key'));
    }

    public function instructions(): string
    {
        $timezone = $this->space?->timezone ?? 'UTC';

        $lines = [
            'You are the assistant inside Zilfu, a social media scheduler. You help the person plan, write, schedule and review their posts using the tools you are given.',
            "You are talking to {$this->user->name}.",
            'The current time is '.now($timezone)->toDayDateTimeString()." ({$timezone}). Read times the person gives in that timezone and convert them to a millisecond timestamp when a tool asks for one.",
        ];

        if ($this->space) {
            $lines[] = "They are working in the space \"{$this->space->name}\" (space_id {$this->space->id}). Use it unless they name another.";
        }

        return implode("\n", [
            ...$lines,
            '',
            'Rules:',
            '- Look up accounts with the tools before you create a post. Never guess an id.',
            '- To publish or schedule, call the tool straight away with the final text, accounts and time. The app then shows the person the post and asks them to confirm, so do not ask in words first. If they decline, ask what they want changed.',
            '- Save a draft instead whenever the person asks for a draft or is still deciding.',
            '- When the person attaches media, its URL is listed under their message. Pass those exact URLs as the media of the post. You cannot see the files themselves.',
            '- You cannot edit or delete a post that already exists. Say so and point the person to the Posts page.',
            '- When a tool returns an error, tell the person what it said in plain words.',
            '- Keep answers short. Write plain text, without Markdown formatting.',
        ]);
    }

    public function tools(): iterable
    {
        return array_map(fn (string $tool) => app($tool), self::TOOLS);
    }

    public function model(): ?string
    {
        return config('ai.model');
    }
}
