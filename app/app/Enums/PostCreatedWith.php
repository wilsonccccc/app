<?php

namespace App\Enums;

enum PostCreatedWith: string
{
    case Web = 'web';
    case Api = 'api';
    case Cli = 'cli';
    case Mcp = 'mcp';
    case Import = 'import';
}
