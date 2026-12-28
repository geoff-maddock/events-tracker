<?php

namespace App\Mail;

use App\Mail\Concerns\HasUnsubscribeLink;
use App\Mail\Concerns\TracksEmailClicks;
use App\Models\Entity;
use App\Models\User;
use App\Services\Utm;
use Illuminate\Bus\Queueable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class EntityReminder extends Mailable
{
    use HasUnsubscribeLink;
    use Queueable;
    use SerializesModels;
    use TracksEmailClicks;

    public string $url;

    public string $site;

    public string $admin_email;

    public string $reply_email;

    public string $feedback_email;

    public Entity $entity;

    public Collection $upcomingEvents;

    public Collection $relatedEntities;

    public Collection $frequentVenues;

    /**
     * Create a new message instance.
     */
    public function __construct(
        string $url,
        string $site,
        string $admin_email,
        string $reply_email,
        string $feedback_email,
        Entity $entity,
        Collection $upcomingEvents,
        Collection $relatedEntities,
        Collection $frequentVenues
    ) {
        $this->url = $url;
        $this->site = $site;
        $this->admin_email = $admin_email;
        $this->reply_email = $reply_email;
        $this->feedback_email = $feedback_email;
        $this->entity = $entity;
        $this->upcomingEvents = $upcomingEvents;
        $this->relatedEntities = $relatedEntities;
        $this->frequentVenues = $frequentVenues;
    }

    /**
     * Build the message.
     */
    public function build(): EntityReminder
    {
        return $this->markdown('emails.entity-reminder-markdown')
            ->from($this->reply_email, $this->site)
            ->replyTo($this->feedback_email, $this->site)
            ->subject($this->site.': A friendly reminder - '.$this->entity->name)
            ->withUnsubscribeLink();
    }

    /** @return array{oneClick: string, page: string}|null */
    protected function unsubscribeUrls(): ?array
    {
        return $this->contactUnsubscribeUrls();
    }

    /** a page's contact, not a member */
    protected function clickTrackedUser(): ?User
    {
        return null;
    }

    protected function linkCampaign(): string
    {
        return Utm::PAGE;
    }
}
