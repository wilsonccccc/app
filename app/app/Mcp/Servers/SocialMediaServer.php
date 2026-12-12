<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools\Accounts\ListAccountsTool;
use App\Mcp\Tools\Accounts\ListBoardsTool;
use App\Mcp\Tools\Analytics\GetAccountAnalyticsTool;
use App\Mcp\Tools\Analytics\ListAccountAnalyticsTool;
use App\Mcp\Tools\Analytics\ListAccountPostsTool;
use App\Mcp\Tools\Comments\DeletePostCommentTool;
use App\Mcp\Tools\Comments\SetPostCommentTool;
use App\Mcp\Tools\Media\GetUploadTool;
use App\Mcp\Tools\Media\RequestUploadTool;
use App\Mcp\Tools\PingTool;
use App\Mcp\Tools\Posts\CreatePostsTool;
use App\Mcp\Tools\Posts\DeletePostTool;
use App\Mcp\Tools\Posts\GetPostTool;
use App\Mcp\Tools\Posts\ListPostsTool;
use App\Mcp\Tools\Posts\RetryPostTool;
use App\Mcp\Tools\Posts\UpdatePostTool;
use App\Mcp\Tools\Session\GetSessionTool;
use App\Mcp\Tools\Slots\CreateSlotsTool;
use App\Mcp\Tools\Slots\DeleteSlotTool;
use App\Mcp\Tools\Slots\ListFreeSlotsTool;
use App\Mcp\Tools\Slots\ListSlotsTool;
use App\Mcp\Tools\Spaces\ListSpacesTool;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

#[Name('Social Media Server')]
#[Version('0.1.0')]
#[Instructions('MCP server for the social media scheduling app.')]
class SocialMediaServer extends Server
{
    protected array $tools = [
        PingTool::class,
        GetSessionTool::class,
        ListSpacesTool::class,
        ListAccountsTool::class,
        ListBoardsTool::class,
        ListSlotsTool::class,
        ListFreeSlotsTool::class,
        CreateSlotsTool::class,
        DeleteSlotTool::class,
        ListPostsTool::class,
        GetPostTool::class,
        CreatePostsTool::class,
        UpdatePostTool::class,
        DeletePostTool::class,
        RetryPostTool::class,
        SetPostCommentTool::class,
        DeletePostCommentTool::class,
        RequestUploadTool::class,
        GetUploadTool::class,
        ListAccountAnalyticsTool::class,
        GetAccountAnalyticsTool::class,
        ListAccountPostsTool::class,
    ];

    protected array $resources = [
        //
    ];

    protected array $prompts = [
        //
    ];
}
