<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\FunnelEvents;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gives a script that asked for them the analytics events of what it has just
 * done, in a header, since no page follows to send them (#2579).
 */
class SendFunnelEvents
{
    public function __construct(private readonly FunnelEvents $funnel)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // a script never sees the headers of a redirect, only those of the page after it
        if ($request->hasHeader(FunnelEvents::HEADER) && !$response->isRedirection()
            && [] !== ($events = $this->funnel->pull($request))) {
            $response->headers->set(FunnelEvents::HEADER, (string) json_encode($events));
        }

        return $response;
    }
}
