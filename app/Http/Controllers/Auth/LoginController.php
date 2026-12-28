<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Providers\RouteServiceProvider;
use App\Services\FunnelEvents;
use App\Services\PendingActions;
use Illuminate\Foundation\Auth\AuthenticatesUsers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Redirect;
use Response;

class LoginController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Login Controller
    |--------------------------------------------------------------------------
    |
    | This controller handles authenticating users for the application and
    | redirecting them to your home screen. The controller uses a trait
    | to conveniently provide its functionality to your applications.
    |
    */

    use AuthenticatesUsers;

    /**
     * Show the application's login form.
     *
     * @return \Illuminate\View\View
     */
    public function showLoginForm(Request $request)
    {
        // a guest's Follow or "I'm going" brought them here: say what signing in will do (#2578)
        return view('auth.login-tw', ['pendingPrompt' => app(PendingActions::class)->prompt($request, 'Sign in')]);
    }

    /**
     * Signed in: finish a Follow or "I'm going" clicked while signed out, and go
     * back to that page. Null keeps the normal redirect.
     *
     * @param  User  $user
     */
    protected function authenticated(Request $request, $user): ?RedirectResponse
    {
        if (!$user->isSuspendedOrBanned()) {
            app(FunnelEvents::class)->login($request);
        }

        return app(PendingActions::class)->complete($request, $user);
    }

    /**
     * Where to redirect users after login.
     *
     * @var string
     */
    protected $redirectTo = RouteServiceProvider::HOME;

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('guest')->except('logout');
    }
    
    public function logout(Request $request): Response | JsonResponse | RedirectResponse
    {
        $prev = url()->previous();

        $this->guard()->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        if ($response = $this->loggedOut($request)) {
            return $response;
        }

        return $request->wantsJson()
            ? new JsonResponse([], 204)
            : redirect($prev);
    }
}
