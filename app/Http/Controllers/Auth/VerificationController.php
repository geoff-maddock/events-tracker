<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Providers\RouteServiceProvider;
use App\Services\FunnelEvents;
use App\Services\Outreach\OutreachClaims;
use App\Services\PendingActions;
use Illuminate\Foundation\Auth\VerifiesEmails;
use Illuminate\Http\Request;
use Illuminate\Auth\Events\Verified;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

class VerificationController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Email Verification Controller
    |--------------------------------------------------------------------------
    |
    | This controller is responsible for handling email verification for any
    | user that recently registered with the application. Emails may also
    | be re-sent if the user didn't receive the original email message.
    |
    */

    use VerifiesEmails;

    /**
     * Show the email verification notice.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\View\View|\Illuminate\Http\RedirectResponse
     */
    public function show(Request $request)
    {
        // Guard against null user (should be prevented by middleware, but defensive)
        if (!$request->user()) {
            return redirect()->route('login');
        }

        return $request->user()->hasVerifiedEmail()
            ? redirect($this->redirectPath())
            : view('auth.verify-tw');
    }

    /**
     * Where to redirect users after verification.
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
        $this->middleware('auth')->only(['show', 'resend']);
        $this->middleware('throttle:6,1')->only('verify', 'resend');
    }

    /**
     * Where to go once verified: back to a personal claim link when one
     * brought this user here, otherwise $redirectTo.
     */
    public function redirectPath(): string
    {
        $claim = app(OutreachClaims::class)->redirectAfterAuth(request());

        return $claim?->getTargetUrl() ?? $this->redirectTo;
    }

    // Override the trait method to not rely on $request->user()
    public function verify(Request $request)
    {
        // Defense in depth: the `signed` middleware on the route already
        // enforces this, but reject unsigned requests here too in case a
        // future route refactor drops the middleware.
        // The verification URL is generated with a relative signature (see
        // AuthServiceProvider::VerifyEmail::createUrlUsing) so it can be
        // prefixed by a frontend host; validate it accordingly.
        abort_unless($request->hasValidSignature(absolute: false), 403);

        $userId = (int) $request->route('id');
        $hash = (string) $request->route('hash');

        $user = User::findOrFail($userId);

        // Validate the email hash from the URL
        if (! hash_equals($hash, sha1($user->getEmailForVerification()))) {
            return redirect()->route('login')->with('status', 'Invalid verification link.');
        }

        if ($user->hasVerifiedEmail()) {
            return redirect($this->redirectPath())->with('status', 'Email already verified.');
        }

        // a changed email may be mistyped, so its link must not sign anyone in (#2321)
        $emailChange = null !== $user->email_change_pending_at;

        if ($user->markEmailAsVerified()) {
            event(new Verified($user));
        }

        if ($emailChange && Auth::id() !== $user->id) {
            return redirect()->route('login')->with('status', 'Your new email address is verified. Please log in.');
        }

        // a changed address isn't a new member
        if (!$emailChange) {
            app(FunnelEvents::class)->verify($request);
        }

        // Optional: auto-login after verification
        Auth::login($user);

        // a Follow or "I'm going" clicked before signing up is done now, back on that page (#2578)
        if ($done = app(PendingActions::class)->complete($request, $user)) {
            return $done->with('verified', true);
        }

        return redirect($this->redirectPath())->with('verified', true);
    }
}
