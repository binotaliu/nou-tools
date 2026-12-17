<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route;

/**
 * The framework keys an inline `throttle:n,m` limit on the visitor alone, so
 * every such route shares one counter: a few page-load requests would use up
 * the allowance of a stricter route. This keys the counter per route as well.
 */
class ThrottleRequestsPerRoute extends ThrottleRequests
{
    /**
     * @param  Request  $request
     */
    protected function resolveRequestSignature($request): string
    {
        $signature = parent::resolveRequestSignature($request);
        $route = $request->route();

        if (! $route instanceof Route) {
            return $signature;
        }

        return $signature.'|'.implode(',', $route->methods()).' '.$route->uri();
    }
}
