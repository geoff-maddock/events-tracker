<?php

namespace App\Mail;

use App\Models\OutreachMessage;
use Illuminate\Mail\Mailable;

/**
 * One outreach message, sent as the admin wrote it: plain text only, with no
 * HTML part, tracking or rewritten links. Headers come from config('outreach.mail').
 */
class OutreachEmail extends Mailable
{
    public function __construct(public OutreachMessage $outreachMessage)
    {
    }

    public function build(): self
    {
        $mail = config('outreach.mail');
        $replyTo = (string) $mail['reply_to'];

        $this->text('emails.outreach-plain', ['body' => $this->outreachMessage->body])
            ->from((string) $mail['from_address'], $mail['from_name'] ? (string) $mail['from_name'] : null)
            ->replyTo($replyTo)
            ->subject((string) $this->outreachMessage->subject);

        if (filter_var($mail['bcc_reply_to'], FILTER_VALIDATE_BOOLEAN)) {
            $this->bcc($replyTo);
        }

        return $this;
    }
}
