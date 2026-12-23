<?php

namespace App\Http\Middleware;

use App\Models\McpToken;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Signs in an /mcp call from its bearer token, for that call only. The account is checked every time, so
 * deactivating someone cuts off their connector at once.
 */
class AuthenticateMcp
{
    public function handle(Request $request, Closure $next)
    {
        $token = McpToken::findValid($request->bearerToken());
        $user = $token?->user;

        if (! $user || ! $user->is_active || $user->is_disabled || $user->must_change_password) {
            return response()->json(['message' => 'Invalid or expired connector token.'], 401);
        }

        if (! $token->last_used_at || $token->last_used_at->lt(now()->subMinute())) {
            $token->forceFill(['last_used_at' => now()])->save();
        }

        Auth::setUser($user);

        return $next($request);
    }
}
