<?php

namespace App\Services\Outreach;

use App\Mail\OutreachEmail;
use App\Models\EmailOptOut;
use App\Models\EmailSuppression;
use App\Models\OutreachMessage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Sends one outreach email draft when an admin clicks Send, and records it.
 *
 * This is the only place the app sends an outreach message. It sends one draft
 * per call (there is no bulk send) and checks again at send time what the
 * draft form checked: do-not-contact, an opted-out address, and the address
 * still being one of the page's own. A refusal or failure leaves the draft.
 */
class OutreachMailer
{
    public function __construct(private readonly MessageComposer $composer)
    {
    }

    /** True once a from address and a reply-to address are set. */
    public function configured(): bool
    {
        return filled(config('outreach.mail.from_address')) && filled(config('outreach.mail.reply_to'));
    }

    /**
     * @throws OutreachSendRefused
     */
    public function send(OutreachMessage $message): void
    {
        if (! $this->configured()) {
            throw new OutreachSendRefused('Sending from the app is not set up: OUTREACH_FROM_ADDRESS and OUTREACH_REPLY_TO are needed.');
        }
        if ($message->status !== OutreachMessage::STATUS_DRAFT) {
            throw new OutreachSendRefused('That message was already marked as '.str_replace('_', ' ', $message->status).'.');
        }
        if ($message->channel !== OutreachMessage::CHANNEL_EMAIL) {
            throw new OutreachSendRefused('Only an email can be sent from the app.');
        }

        $entity = $message->entity;
        if ($entity->outreach()->whereNotNull('do_not_contact_at')->exists()) {
            throw new OutreachSendRefused($entity->name.' asked not to be contacted.');
        }
        if (EmailOptOut::isOptedOut($message->address, EmailOptOut::LIST_ENTITY_CONTACT)) {
            throw new OutreachSendRefused($message->address.' asked not to get these emails.');
        }
        if (EmailSuppression::isSuppressed($message->address)) {
            throw new OutreachSendRefused($message->address.' is on the bounce and complaint list, so it was not sent.');
        }
        $own = collect($this->composer->channels($entity))
            ->contains(fn (array $c) => $c['channel'] === OutreachMessage::CHANNEL_EMAIL && $c['address'] === $message->address);
        if (! $own) {
            throw new OutreachSendRefused($message->address.' is no longer one of '.$entity->name.'\'s addresses.');
        }

        try {
            $sent = Mail::to($message->address)->send(new OutreachEmail($message));
        } catch (Throwable $e) {
            Log::warning('Outreach email not sent', ['message_id' => $message->id, 'error' => $e->getMessage()]);

            throw new OutreachSendRefused('The mail service did not take the message: '.$e->getMessage());
        }

        if ($sent === null) {
            // a MessageSending listener (BlockSuppressedRecipients) cancelled it
            throw new OutreachSendRefused('The message to '.$message->address.' was stopped before sending.');
        }

        $message->update([
            'status' => OutreachMessage::STATUS_SENT,
            'sent_at' => now(),
            'status_changed_at' => now(),
            'sent_via' => OutreachMessage::SENT_VIA_APP,
            'mail_message_id' => $sent->getMessageId(),
        ]);
    }
}
