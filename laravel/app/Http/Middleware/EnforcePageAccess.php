<?php

namespace App\Http\Middleware;

use App\Support\PageAccess;
use Closure;
use Illuminate\Http\Request;

/**
 * Typing the address of a page you can't use gets "not found" rather than a refusal, which would confirm it
 * exists. Signed-out visitors get the page shell as before, which only offers sign-in; the check applies once
 * the reload after signing in carries their session.
 */
class EnforcePageAccess
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        if ($user && $request->isMethod('GET')) {
            $rule = PageAccess::rule($request->path());
            if ($rule !== null && ! (is_array($rule) && ! empty($rule['menu_only']))) {
                abort_unless((new PageAccess($user))->allows($request->path()), 404);
            }
        }

        return $next($request);
    }
}
