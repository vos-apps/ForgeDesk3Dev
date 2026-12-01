<?php

namespace App\Http\Middleware;

use App\Support\Pricing;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Removes prices from API JSON for signed-in users without `pricing.view`. */
class RedactPricing
{
    /** Fleet costs have their own permission (fleet.costs.view). */
    private const EXEMPT = ['api/v1/field-asset*', 'api/v1/fleet/*'];

    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        if ($response instanceof JsonResponse && $request->user() && ! $request->is(...self::EXEMPT)
            && ! Pricing::visible($request->user())) {
            $response->setData(Pricing::redact($response->getData()));
        }

        return $response;
    }
}
