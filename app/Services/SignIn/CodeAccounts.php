<?php

namespace App\Services\SignIn;

use App\Models\Activity;
use App\Models\Profile;
use App\Models\User;
use App\Services\Signup\SignupRiskScorer;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * The account behind an address that an emailed code has just proved (#2581):
 * the member's own, or a new one.
 */
class CodeAccounts
{
    /** the name a new account has until its owner picks one: "Member 48213" */
    private const PLACEHOLDER_NAME = '/^Member \d{5}$/';

    /**
     * The existing account for this address, verified by the code if it wasn't
     * yet; null when there is none.
     */
    public function existing(string $email): ?User
    {
        $user = User::where('email', $email)->first();

        // the database matches accents loosely; the code proved this exact address
        if (null === $user || LoginCodes::normalize($user->email) !== LoginCodes::normalize($email)) {
            return null;
        }

        return $user;
    }

    /**
     * An address someone's account was changed to and never confirmed (#2321). It
     * may be mistyped, so whoever reads its mail must not get into that account.
     */
    public function isUnconfirmedChange(User $user): bool
    {
        return null !== $user->email_change_pending_at;
    }

    /**
     * The code verifies an address that signed up with a password and never
     * clicked the link. Whoever chose that password never showed the address is
     * theirs, so it stops working, along with anything it opened.
     */
    public function verify(User $user): void
    {
        if ($user->hasVerifiedEmail()) {
            return;
        }

        $user->password = Str::random(40);
        $user->setRememberToken(Str::random(60));
        $user->markEmailAsVerified();
        $user->tokens()->delete();

        event(new Verified($user));
        $user->refresh();
    }

    /**
     * Sign up: the same steps as RegisterController, already verified. The name
     * is neutral, since one made from the address would show part of it.
     */
    public function create(Request $request, string $email): User
    {
        $user = new User([
            'name' => 'Member '.random_int(10000, 99999),
            'email' => $email,
            'password' => Str::random(40),
        ]);
        $user->email_verified_at = $user->freshTimestamp();
        $user->save();

        $profile = new Profile();
        $profile->user_id = $user->id;
        $profile->save();

        // score before logging, so the IP burst counts only earlier signups (#2312)
        app(SignupRiskScorer::class)->assessRegistration($user, $request->ip());
        Activity::log($user, null, 1, sprintf('New user registered: %s', str_replace('%', '%%', $user->email)));

        event(new Registered($user));
        // activates the account, unless it scored as risky
        event(new Verified($user));

        return $user->refresh();
    }

    public static function hasPlaceholderName(?string $name): bool
    {
        return 1 === preg_match(self::PLACEHOLDER_NAME, (string) $name);
    }
}
