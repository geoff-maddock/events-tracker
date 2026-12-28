<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * The one-time code for signing in or signing up (#2581). The code is in the
 * subject too, so a phone's notification shows it.
 */
class LoginCodeMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(public string $code, public int $minutes)
    {
    }

    public function build(): self
    {
        $site = (string) config('app.app_name');

        return $this->markdown('emails.login-code-markdown', ['site' => $site, 'url' => (string) config('app.url')])
            ->from((string) config('app.noreplyemail'), $site)
            ->subject($this->code.' is your '.$site.' code');
    }
}
