<?php

use App\Http\Middleware\AuthenticateMcp;
use App\Mcp\Servers\ForgeDeskServer;
use Laravel\Mcp\Facades\Mcp;

// Read-only connector for Claude (docs/mcp-connector.md). Loaded by laravel/mcp, outside the web and api groups:
// no session, and only an McpToken gets in.
Mcp::web('/mcp', ForgeDeskServer::class)->middleware([AuthenticateMcp::class, 'throttle:120,1']);
