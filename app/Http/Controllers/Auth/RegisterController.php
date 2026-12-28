<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Providers\RouteServiceProvider;
use App\Models\Activity;
use App\Models\Profile;
use App\Models\User;
use App\Rules\NotDisposableEmail;
use App\Rules\UntrustedLinks;
use App\Rules\SignupFormSubmission;
use App\Services\FunnelEvents;
use App\Services\Outreach\OutreachClaims;
use App\Services\PendingActions;
use App\Services\Signup\SignupFormToken;
use App\Services\Signup\SignupRiskScorer;
use Illuminate\Foundation\Auth\RegistersUsers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class RegisterController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Register Controller
    |--------------------------------------------------------------------------
    |
    | This controller handles the registration of new users as well as their
    | validation and creation. By default this controller uses a trait to
    | provide this functionality without requiring any additional code.
    |
    */

    use RegistersUsers;

    /**
     * Show the application registration form.
     *
     * @return \Illuminate\View\View
     */
    public function showRegistrationForm(Request $request)
    {
        return view('auth.register-tw', [
            'formToken' => SignupFormToken::issue(),
            // a guest's Follow or "I'm going" brought them here (#2578)
            'pendingPrompt' => app(PendingActions::class)->prompt($request, 'Sign up'),
        ]);
    }

    /**
     * Where to redirect users after registration.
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
        $this->middleware('guest');
        $this->middleware('throttle:registrations')->only('register');
    }

    /**
     * Get a validator for an incoming registration request.
     *
     * @param  array  $data
     * @return \Illuminate\Contracts\Validation\Validator
     */
    protected function validator(array $data)
    {
        return Validator::make($data, [
            'name' => ['required', 'string', 'max:255', new UntrustedLinks(false)],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users', new NotDisposableEmail()],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'g-recaptcha-response' => 'required|captcha',
            // the honeypot and the form timing (#2312); both fail with the same vague message
            SignupFormToken::HONEYPOT => 'prohibited',
            SignupFormToken::FIELD => ['required', new SignupFormSubmission()],
        ], [
            SignupFormToken::HONEYPOT.'.prohibited' => SignupFormSubmission::MESSAGE,
            SignupFormToken::FIELD.'.required' => SignupFormSubmission::MESSAGE,
        ]);
    }

    /**
     * Create a new user instance after a valid registration.
     *
     * @param  array  $data
     * @return \App\Models\User
     */
    protected function create(array $data)
    {
        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
        ]);

        // As api/register does. Without a profile a new member got no weekly digest
        // but did get every new-event alert; the column defaults decide what an
        // empty profile is subscribed to: the weekly digest only (#2083).
        $profile = new Profile();
        $profile->user_id = $user->id;
        $profile->save();

        return $user;
    }

    /**
     * The user has been registered.
     *
     * Registration logs the user straight in and drops them on the homepage,
     * which gave no hint that an activation email was on its way. Flag the
     * session so the layout can surface the "check your email" modal on the
     * page they land on. Returning null keeps the trait's normal redirect /
     * JSON response handling; someone who came from a claim link is sent
     * back to it.
     *
     * @param  \App\Models\User  $user
     */
    protected function registered(Request $request, $user): mixed
    {
        // score before logging, so the IP burst counts only earlier signups (#2312)
        app(SignupRiskScorer::class)->assessRegistration($user, $request->ip());
        Activity::log($user, null, 1, sprintf('New user registered: %s', $user->email));

        app(FunnelEvents::class)->signUp($request);

        if (! $user->hasVerifiedEmail()) {
            $request->session()->flash('show_verification_notice', $user->email);
        }

        if ($request->wantsJson()) {
            return null;
        }

        // signed up from a personal claim link: back to that page
        if ($claim = app(OutreachClaims::class)->redirectAfterAuth($request)) {
            return $claim;
        }

        // signed up to follow or RSVP (#2578): back to that page; it is done once they verify
        return app(PendingActions::class)->complete($request, $user);
    }
}
