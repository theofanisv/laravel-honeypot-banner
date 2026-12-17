<?php

namespace Theograms\HoneypotBanner\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Theograms\HoneypotBanner\HoneypotBanner;

class BlockBannedIps
{
    public function __construct(private HoneypotBanner $banner) {}

    /**
     * Answers a banned IP with an empty response, built here: no exception, no error page, no session.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($this->banner->refuses($request->ip())) {
            return response('', config('honeypot-banner.status'));
        }

        return $next($request);
    }
}
