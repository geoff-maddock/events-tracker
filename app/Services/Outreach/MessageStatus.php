<?php

namespace App\Services\Outreach;

use App\Models\Contact;
use App\Models\EmailOptOut;
use App\Models\Entity;
use App\Models\EntityOutreach;
use App\Models\OutreachMessage;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Sets an outreach message's status and does what it means for the page: a
 * reply or an update entered by hand releases the hold on automatic mail to
 * its contacts (every time it is saved, so a hand-saved reply after a claim
 * link's still releases it); a change to claimed releases it too; a change to
 * declined marks the page do-not-contact and opts an email address out of
 * entity mail.
 */
class MessageStatus
{
    /**
     * @param  bool  $byHand  false when the status comes from the app itself; a
     *                        reply or update then leaves the hold in place
     */
    public function set(OutreachMessage $message, string $status, ?User $by, bool $byHand = true): void
    {
        if ($status === OutreachMessage::STATUS_DRAFT || !in_array($status, OutreachMessage::STATUSES, true)) {
            throw new \InvalidArgumentException('Not a status a message can be set to: '.$status);
        }

        // the log's form resubmits the current status with every notes edit: that
        // is not a change, so the status is not written again and a decline is not
        // made again (one lifted by "Allow contact again" stays lifted)
        $changed = $message->status !== $status;
        $releases = ($changed && $status === OutreachMessage::STATUS_CLAIMED)
            || ($byHand && in_array($status, [OutreachMessage::STATUS_REPLIED, OutreachMessage::STATUS_UPDATED], true));

        if (!$changed && !$releases) {
            return;
        }

        DB::transaction(function () use ($message, $status, $changed, $releases) {
            if ($changed) {
                $message->status = $status;
                $message->status_changed_at = now();
                $message->save();
            }

            if ($releases) {
                $this->releaseHold($this->entityOf($message));
            }

            if ($changed && $status === OutreachMessage::STATUS_DECLINED) {
                $this->decline($message);
            }
        });
    }

    /**
     * Let automatic mail go to all the page's contacts again: its owner got in touch.
     */
    public function releaseHold(Entity $entity): void
    {
        $ids = $entity->contacts()->where('contacts.auto_mail_hold', true)->pluck('contacts.id');

        if ($ids->isNotEmpty()) {
            Contact::query()->whereKey($ids)->update(['auto_mail_hold' => false]);
        }
    }

    private function decline(OutreachMessage $message): void
    {
        $outreach = EntityOutreach::for($this->entityOf($message));
        $outreach->do_not_contact_at = now();
        $outreach->do_not_contact_note = 'Declined ('.$message->channel.' '.$message->address.', '.now()->format('j M Y').')';
        $outreach->save();

        if ($message->channel === OutreachMessage::CHANNEL_EMAIL) {
            EmailOptOut::optOut($message->address, EmailOptOut::LIST_ENTITY_CONTACT);
        }
    }

    /**
     * The message's page, even one that has since been unlisted (the relation hides those from non-admins).
     */
    private function entityOf(OutreachMessage $message): Entity
    {
        return $message->entity ?? Entity::withUnlisted()->findOrFail($message->entity_id);
    }
}
