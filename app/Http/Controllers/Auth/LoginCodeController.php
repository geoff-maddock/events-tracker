<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Providers\RouteServiceProvider;
use App\Rules\NotDisposableEmail;
use App\Rules\SignupFormSubmission;
use App\Services\FunnelEvents;
use App\Services\Outreach\OutreachClaims;
use App\Services\PendingActions;
use App\Services\SignIn\CodeAccounts;
use App\Services\SignIn\LoginCodes;
use App\Services\Signup\SignupFormToken;
use Illuminate\Auth\Events\Failed;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Sign in or sign up with a 6-digit code sent by email (#2581). Both steps are
 * one page: the address, then the code typed back in the same browser. An
 * address without an account gets one once its code is right.
 */
class LoginCodeController extends Controller
{
    public function __construct(private readonly LoginCodes $codes, private readonly CodeAccounts $accounts)
    {
        $this->middleware('guest');
    }

    public function show(Request $request): View
    {
        return view('auth.login-code-tw', [
            'sentTo' => $this->codes->pendingEmail($request),
            // a guest's Follow or "I'm going" brought them here (#2578)
            'pendingPrompt' => app(PendingActions::class)->prompt($request, 'Sign in'),
        ]);
    }

    /**
     * Step one: email a code. The answer doesn't say whether the address has an account.
     */
    public function send(Request $request): RedirectResponse
    {
        // The captcha and the honeypot of the sign-up form. Not its minimum time: one
        // autofilled field takes a person less than that.
        $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'g-recaptcha-response' => 'required|captcha',
            SignupFormToken::HONEYPOT => 'prohibited',
        ], [
            'g-recaptcha-response.*' => 'Please tick the box to show you are a person.',
            SignupFormToken::HONEYPOT.'.prohibited' => SignupFormSubmission::MESSAGE,
        ]);

        $email = (string) $request->input('email');

        // a new account can't have a throwaway address; one an admin made may
        if (!User::where('email', $email)->exists()) {
            $request->validate(['email' => [new NotDisposableEmail()]]);
        }

        $this->codes->send($request, $email);

        return redirect()->route('login.code');
    }

    /**
     * Another code to the same address. No captcha: this browser passed one to get here.
     */
    public function resend(Request $request): RedirectResponse
    {
        if (null === ($email = $this->codes->pendingEmail($request))) {
            return redirect()->route('login.code');
        }

        $this->codes->send($request, $email);

        return redirect()->route('login.code')->with('status', 'We sent a new code. Only the newest one works.');
    }

    /**
     * Start again with another address.
     */
    public function restart(Request $request): RedirectResponse
    {
        $this->codes->forget($request);

        return redirect()->route('login.code');
    }

    /**
     * Step two: the code. Signs in, creating the account when there is none.
     */
    public function verify(Request $request): RedirectResponse
    {
        if (null === ($sentTo = $this->codes->pendingEmail($request))) {
            return redirect()->route('login.code')->with('error', 'Please ask for a new code.');
        }

        $request->validate(['code' => ['required', 'string', 'max:20']], ['code.*' => 'Enter the 6-digit code from the email.']);

        // pasted as "123 456" or "123-456"
        $typed = (string) preg_replace('/\D/', '', (string) $request->input('code'));
        $email = $this->codes->redeem($request, $typed);

        if (null === $email) {
            // logged, and warned about when there are many, as wrong passwords are
            event(new Failed('web', $this->accounts->existing($sentTo), ['email' => $sentTo]));

            return redirect()->route('login.code')->withErrors(['code' => $this->codes->isLive($request)
                ? "That code isn't right. Check the newest email and try again."
                : 'That code no longer works. Send a new one below.']);
        }

        $user = $this->accounts->existing($email);
        $isNew = null === $user;
        // the code also proves the address of a new account, or of one that never opened its link
        $verifies = !$user?->hasVerifiedEmail();

        if (null !== $user) {
            // CheckBanned only sees who is signed in on the next request
            if ($user->isSuspendedOrBanned()) {
                return redirect()->route('login')->with('error', 'Your Account is suspended, please contact Admin.');
            }

            if ($this->accounts->isUnconfirmedChange($user)) {
                return redirect()->route('login')->with('error', 'This address is waiting to be confirmed on an account. Sign in with your password, or click the link in the verification email.');
            }

            $this->accounts->verify($user);
        } else {
            $user = $this->accounts->create($request, $email);
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        $funnel = app(FunnelEvents::class);
        $isNew ? $funnel->signUp($request, 'code') : $funnel->login($request, 'code');
        if ($verifies) {
            $funnel->verify($request);
        }

        $response = app(PendingActions::class)->complete($request, $user)
            ?? app(OutreachClaims::class)->redirectAfterAuth($request)
            ?? redirect()->intended(RouteServiceProvider::HOME);

        return $isNew ? $response->with('new_code_account', true) : $response;
    }
}
