<?php

namespace App\Services\SignIn;

use App\Mail\LoginCodeMail;
use App\Models\LoginCode;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * The 6-digit codes emailed for signing in or signing up (#2581): sends one,
 * and checks the one typed back.
 *
 * A code works only in the browser that asked for it: the session holds the id
 * of its row. Nobody else can guess at it, and someone else asking for a code
 * for the same address doesn't cancel it. It is stored as a keyed hash, works
 * once, and is dead after a few wrong tries or when it expires.
 */
class LoginCodes
{
    public const SESSION_KEY = 'login_code';

    /**
     * Email a new code, replacing the one this browser asked for before.
     *
     * @throws ValidationException when too many were asked for, or the mail can't be sent
     */
    public function send(Request $request, string $email): void
    {
        // An existing member's code goes to the address on their account, never to
        // the one typed: the database matches accents loosely, so "jöhn@" finds "john@".
        $email = User::where('email', $email)->first()->email ?? self::normalize($email);

        $this->limit($request, $email);

        LoginCode::where('expires_at', '<', now()->subHour())->delete();
        $this->forget($request);

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $row = LoginCode::create([
            'email' => $email,
            'code_hash' => self::hash($email, $code),
            'expires_at' => now()->addMinutes(self::minutes()),
        ]);

        // sent now rather than queued: they are waiting for it, and should hear if it failed
        try {
            Mail::to($email)->send(new LoginCodeMail($code, self::minutes()));
        } catch (Throwable $e) {
            report($e);
            $row->delete();

            throw ValidationException::withMessages(['email' => "We couldn't send the email. Please try again in a few minutes."]);
        }

        $request->session()->put(self::SESSION_KEY, ['id' => $row->id, 'email' => $email]);
    }

    /**
     * The address this browser's code was sent to, or null when it hasn't asked for one.
     */
    public function pendingEmail(Request $request): ?string
    {
        $pending = $request->session()->get(self::SESSION_KEY);

        return is_array($pending) && is_int($pending['id'] ?? null) && is_string($pending['email'] ?? null)
            ? $pending['email']
            : null;
    }

    /**
     * Use up this browser's code. Returns the address it proves, or null when
     * the code is wrong, expired, already used or tried too often.
     */
    public function redeem(Request $request, string $typed): ?string
    {
        $email = $this->pendingEmail($request);

        if (null === $email) {
            return null;
        }

        $id = $request->session()->get(self::SESSION_KEY)['id'];

        // count the try before comparing, in one statement, so parallel requests can't have extra ones
        $counted = LoginCode::whereKey($id)
            ->where('attempts', '<', (int) config('signup.codes.max_attempts'))
            ->where('expires_at', '>', now())
            ->increment('attempts');

        $row = 1 === $counted ? LoginCode::find($id) : null;

        if (null === $row || !hash_equals($row->code_hash, self::hash($email, $typed))) {
            return null;
        }

        // whoever deletes the row has used the code; a second request in parallel deletes nothing
        if (1 !== LoginCode::whereKey($id)->delete()) {
            return null;
        }

        $request->session()->forget(self::SESSION_KEY);

        return $email;
    }

    /**
     * Whether this browser's code can still be typed in.
     */
    public function isLive(Request $request): bool
    {
        return null !== $this->pendingEmail($request)
            && LoginCode::whereKey($request->session()->get(self::SESSION_KEY)['id'])
                ->where('attempts', '<', (int) config('signup.codes.max_attempts'))
                ->where('expires_at', '>', now())
                ->exists();
    }

    /**
     * Drop this browser's code, to start again with another address.
     */
    public function forget(Request $request): void
    {
        if (null !== $this->pendingEmail($request)) {
            LoginCode::whereKey($request->session()->get(self::SESSION_KEY)['id'])->delete();
        }

        $request->session()->forget(self::SESSION_KEY);
    }

    public static function normalize(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    private static function minutes(): int
    {
        return (int) config('signup.codes.minutes');
    }

    /**
     * Keyed with the app key: a plain hash of six digits is reversed in no time.
     */
    private static function hash(string $email, string $code): string
    {
        return hash_hmac('sha256', self::normalize($email).'|'.$code, (string) config('app.key'));
    }

    /**
     * The answer is the same for a member's address and an unknown one.
     *
     * @throws ValidationException
     */
    private function limit(Request $request, string $email): void
    {
        $address = sha1(self::normalize($email));

        $limits = [
            ['login-code:ip:'.$request->ip(), (int) config('signup.codes.per_ip_per_hour'), 3600],
            ['login-code:hour:'.$address, (int) config('signup.codes.per_address_per_hour'), 3600],
            ['login-code:day:'.$address, (int) config('signup.codes.per_address_per_day'), 86400],
        ];

        foreach ($limits as [$key, $max, $seconds]) {
            if (RateLimiter::hit($key, $seconds) > $max) {
                $minutes = max(1, (int) ceil(RateLimiter::availableIn($key) / 60));
                $wait = $minutes < 60 ? $minutes.' '.($minutes === 1 ? 'minute' : 'minutes') : 'a few hours';

                throw ValidationException::withMessages(['email' => "Too many codes were asked for. Please try again in {$wait}."]);
            }
        }
    }
}
