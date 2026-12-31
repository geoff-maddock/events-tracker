<?php

namespace App\Http\Middleware;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession as Middleware;

/**
 * Ends a session that was started with an older password, so changing a password
 * signs out every other browser. A session that has no password hash yet takes on
 * the current one. The api group's cookie sessions are checked by Sanctum's own
 * version (config/sanctum.php).
 */
class AuthenticateSession extends Middleware
{
    /**
     * @param  \Illuminate\Http\Request  $request
     *
     * @throws AuthenticationException
     */
    protected function logout($request)
    {
        try {
            parent::logout($request);
        } finally {
            // shown on the sign-in page they are sent to
            $request->session()->flash('sign_in_reason', 'Your password was changed. Sign in again with the new one.');
        }
    }

    /**
     * The pages sign in with the web guard, whatever the default guard is by now.
     */
    protected function guard(): Guard
    {
        return $this->auth->guard('web');
    }

    protected function redirectTo(Request $request): string
    {
        return route('login');
    }
}
