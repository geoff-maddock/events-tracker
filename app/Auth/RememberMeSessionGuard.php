<?php

namespace App\Auth;

use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Auth\Authenticatable;

class RememberMeSessionGuard extends SessionGuard
{
    // 1 year in minutes
    const REMEMBER_DURATION_MINUTES = 365 * 24 * 60;

    protected function getRememberDuration(): int
    {
        return self::REMEMBER_DURATION_MINUTES;
    }

    /**
     * After a password change: when it is the account signed in here, this browser
     * goes on with the new password. The session and the remember cookie both hold a
     * hash of it, which is what signs every other browser out.
     */
    public function continueWithNewPassword(Authenticatable $user): void
    {
        if (!$this->hasUser() || $this->id() !== $user->getAuthIdentifier()) {
            return;
        }

        $this->setUser($user);

        if (null !== $this->recaller()) {
            $this->queueRecallerCookie($user);
        }
    }
}
