<?php

namespace App\Services\Outreach;

use App\Models\Contact;
use App\Models\Entity;
use App\Models\OutreachMessage;
use App\Models\User;
use Illuminate\Support\Facades\Route;

/**
 * Fills in an outreach template for one page and builds the links the send
 * helper offers (mailto:, Instagram's direct message). Nothing here sends
 * anything: the admin presses send in their own mail app or Instagram.
 */
class MessageComposer
{
    /**
     * The text with its placeholders filled in, all in one pass, so a value
     * that itself looks like a placeholder (a page named "{{url}}") is kept
     * as written. A null claim URL leaves {{claim_link}} empty.
     */
    public function render(string $text, Entity $entity, User $sender, ?Contact $contact = null, ?string $claimUrl = null): string
    {
        $values = [
            'name' => (string) $entity->name,
            'url' => route('entities.show', $entity),
            'claim_link' => (string) $claimUrl,
            'contact_name' => trim((string) $contact?->name) !== '' ? (string) $contact?->name : (string) $entity->name,
            'sender_name' => (string) $sender->name,
        ];

        $map = [];
        foreach ($values as $key => $value) {
            $map['{{'.$key.'}}'] = $value;
            $map['{{ '.$key.' }}'] = $value;
        }

        return strtr($text, $map);
    }

    /**
     * The Instagram handle in what was typed into the page's Instagram field:
     * a handle, "@handle" or a profile URL. Null when there is no usable one.
     */
    public function instagramHandle(?string $raw): ?string
    {
        $handle = trim((string) $raw);
        $handle = (string) preg_replace('#^(?:https?://)?(?:www\.)?instagram\.com/#i', '', $handle);
        $handle = ltrim($handle, '@');
        $handle = (string) preg_replace('#[/?\#].*$#s', '', $handle);

        return preg_match('/^[A-Za-z0-9._]{1,30}$/', $handle) ? $handle : null;
    }

    /**
     * A mailto: link with the subject and body percent-encoded, line breaks as CRLF.
     */
    public function mailto(string $to, string $subject, string $body): string
    {
        return $this->mailtoWithoutBody($to, $subject).'&body='.$this->encodeBody($body);
    }

    /**
     * A mailto: link that carries only the address and subject, for a message
     * too long to fit in a link.
     */
    public function mailtoWithoutBody(string $to, string $subject): string
    {
        return 'mailto:'.str_replace('%40', '@', rawurlencode(trim($to))).'?subject='.rawurlencode($subject);
    }

    /**
     * Whether some mail clients would cut the link off.
     */
    public function mailtoTooLong(string $mailto): bool
    {
        return strlen($mailto) > (int) config('outreach.mailto_max_length');
    }

    /**
     * The body percent-encoded, every line break as CRLF (%0D%0A), as RFC 6068 asks.
     */
    private function encodeBody(string $body): string
    {
        $body = str_replace(["\r\n", "\r"], "\n", $body);

        return str_replace('%0A', '%0D%0A', rawurlencode($body));
    }

    public function instagramUrl(string $handle): string
    {
        return 'https://ig.me/m/'.rawurlencode($handle);
    }

    /**
     * The ways to write to a page: each contact with an email address, then
     * its Instagram account when the handle is usable. Not limited to
     * contacts that get automatic mail: a person writes these by hand.
     *
     * @return list<array{channel: string, address: string, contact_id: int|null, label: string}>
     */
    public function channels(Entity $entity): array
    {
        $channels = [];

        /** @var \Illuminate\Database\Eloquent\Collection<int, Contact> $contacts */
        $contacts = $entity->contacts()->orderBy('contacts.id')->get();
        foreach ($contacts as $contact) {
            $email = trim((string) $contact->email);
            // one usable address only: not empty, not two pasted into one field
            if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                continue;
            }
            $name = trim((string) $contact->name);
            $channels[] = [
                'channel' => OutreachMessage::CHANNEL_EMAIL,
                'address' => $email,
                'contact_id' => (int) $contact->id,
                'label' => $name !== '' ? $email.' ('.$name.')' : $email,
            ];
        }

        $handle = $this->instagramHandle($entity->instagram_username);
        if ($handle !== null) {
            $channels[] = [
                'channel' => OutreachMessage::CHANNEL_INSTAGRAM,
                'address' => $handle,
                'contact_id' => null,
                'label' => '@'.$handle.' (Instagram)',
            ];
        }

        return $channels;
    }

    /**
     * The personal claim link for a token, or '' until the claim pages exist.
     */
    public function claimUrl(string $token): string
    {
        return Route::has('outreach.claim.show') ? route('outreach.claim.show', $token) : '';
    }
}
