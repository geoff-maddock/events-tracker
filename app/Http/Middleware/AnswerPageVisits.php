<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\PageVisits;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A page change without a reload (#2607) can be redirected to a page that has to
 * load in full, such as the login form. Tell the browser to load it, before the
 * page is built: building it here would use up the flash message and the form
 * errors that the real load is about to show.
 */
class AnswerPageVisits
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!$request->isMethod('GET') || !$request->hasHeader(PageVisits::HEADER) || PageVisits::covers($request->path())) {
            return $next($request);
        }

        $request->session()->reflash();

        return response('<!DOCTYPE html><html><head><meta name="turbo-visit-control" content="reload"><title></title></head><body></body></html>')
            ->header('Cache-Control', 'no-store');
    }
}
