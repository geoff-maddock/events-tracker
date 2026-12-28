<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;

class VerifyCsrfToken extends PreventRequestForgery
{
    /**
     * The URIs that should be excluded from CSRF verification.
     *
     * @var array<int, string>
     */
    protected $except = [
        // browsers send CSP violation reports without a token
        'csp-report',
        // RFC 8058 one-click unsubscribe POSTs from mail clients; the signed URL is the credential
        'email/unsubscribe/*',
        // SNS bounce/complaint notifications, verified by their SNS signature
        'webhooks/ses',
        // api/* is no longer excluded (#2166): token and basic-auth API calls aren't
        // session requests, so Sanctum never applies this to them; only session calls
        // from the site's own (stateful) domains are checked.
    ];

    /**
     * Laravel 13 lets a request through without a token when the browser says it is
     * from the same origin (Sec-Fetch-Site). A script can send that header too, and
     * page views and ticket clicks count on the token to keep crawlers out (#2584),
     * so the token is always checked here.
     *
     * @param \Illuminate\Http\Request $request
     */
    protected function hasValidOrigin($request): bool
    {
        return false;
    }
}
