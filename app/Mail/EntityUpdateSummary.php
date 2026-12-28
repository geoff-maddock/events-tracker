<?php

namespace App\Mail;

use App\Mail\Concerns\HasUnsubscribeLink;
use App\Mail\Concerns\TracksEmailClicks;
use App\Models\Entity;
use App\Models\User;
use App\Services\Utm;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class EntityUpdateSummary extends Mailable
{
    use HasUnsubscribeLink;
    use Queueable;
    use SerializesModels;
    use TracksEmailClicks;

    public string $url;

    public string $site;

    public string $admin_email;

    public string $reply_email;

    public Entity $entity;

    public Collection $upcomingEvents;

    public Collection $pastEvents;

    public Collection $frequentlyPerformsWith;

    public Collection $frequentlyPerformsAt;

    /**
     * Create a new message instance.
     *
     * @return void
     */
    public function __construct(
        string $url,
        string $site,
        string $admin_email,
        string $reply_email,
        Entity $entity,
        Collection $upcomingEvents,
        Collection $pastEvents,
        Collection $frequentlyPerformsWith,
        Collection $frequentlyPerformsAt
    ) {
        $this->url = $url;
        $this->site = $site;
        $this->admin_email = $admin_email;
        $this->reply_email = $reply_email;
        $this->entity = $entity;
        $this->upcomingEvents = $upcomingEvents;
        $this->pastEvents = $pastEvents;
        $this->frequentlyPerformsWith = $frequentlyPerformsWith;
        $this->frequentlyPerformsAt = $frequentlyPerformsAt;
    }

    /**
     * Build the message.
     */
    public function build(): EntityUpdateSummary
    {
        $dt = Carbon::now();

        return $this->markdown('emails.entity-update-summary-markdown')
            ->from($this->reply_email, $this->site)
            ->subject($this->site . ': Update Summary for ' . $this->entity->name . ' - ' . $dt->format('F Y'))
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
