<?php

namespace App\Ai\Tools;

use App\Mcp\Tools\Posts\CreatePostsTool;
use Illuminate\Support\Facades\Cache;
use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Tools\McpServerTool;
use Laravel\Ai\Tools\Request;

/**
 * The MCP post tool as the chat runs it: anything that would go out, now or
 * on a schedule, stops for the person to confirm. A draft changes nothing
 * anyone else can see, so it is saved without asking.
 *
 * An external MCP client has its own confirmation step. In the chat this is
 * the only one, and it cannot be left to the model remembering to ask.
 */
class CreatePostsWithConfirmation extends McpServerTool
{
    public function __construct(CreatePostsTool $tool)
    {
        parent::__construct($tool);
    }

    /**
     * The cache key under which a tool call is remembered as run.
     */
    public static function ranKey(int|string $userId, string $toolCallId): string
    {
        return "assistant:ran:{$userId}:".hash('sha256', $toolCallId);
    }

    /**
     * Run a tool call once, however often the browser sends it.
     *
     * The conversation lives in the browser, so the browser is what says a
     * confirmed post is still waiting to be created. When the answer to a
     * confirmation is cut off on its way back, that copy never learns the post
     * was made and would have it made again. The claim is taken before the
     * call runs, so two requests racing each other cannot both get through.
     */
    public function handle(Request $request): string
    {
        $id = $request->toolCallId();

        if ($id !== null && ! Cache::add(self::ranKey(auth()->id(), $id), true, now()->addDay())) {
            return 'This request was already carried out once and was not run again. Look the posts up before trying again.';
        }

        return parent::handle($request);
    }

    protected function needsApproval(Request $request): Approval|bool
    {
        return $request->boolean('is_draft')
            ? false
            : Approval::required('Publishing or scheduling a post needs your confirmation.');
    }
}
