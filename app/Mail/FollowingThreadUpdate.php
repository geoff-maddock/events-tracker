<?php

namespace App\Mail;

use App\Mail\Concerns\HasUnsubscribeLink;
use App\Mail\Concerns\TracksEmailClicks;
use App\Models\Series;
use App\Models\Tag;
use App\Models\Thread;
use App\Models\User;
use App\Services\EmailPreferences;
use App\Services\Utm;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class FollowingThreadUpdate extends Mailable
{
    use HasUnsubscribeLink;
    use Queueable;
    use SerializesModels;
    use TracksEmailClicks;

    public string $url;

    public string $site;

    public string $admin_email;

    public string $reply_email;

    public ?User $user;

    public ?Thread $thread;

    public ?Tag $tag;

    // set when the follow that triggered this mail is of a series rather than a tag
    public ?Series $series;

    /**
     * Create a new message instance.
     *
     * @return void
     */
    public function __construct(string $url, string $site, string $admin_email, string $reply_email, ?User $user, ?Thread $thread, ?Tag $tag = null, ?Series $series = null)
    {
        $this->url = $url;
        $this->site = $site;
        $this->admin_email = $admin_email;
        $this->reply_email = $reply_email;
        $this->user = $user;
        $this->thread = $thread;
        $this->tag = $tag;
        $this->series = $series;
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        $dt = Carbon::now();

        return $this->markdown('emails.following-thread-update-markdown')
            ->from($this->reply_email, $this->site)
            ->subject($this->site.': '.($this->tag->name ?? $this->series?->name).' :: '.$this->thread?->created_at->format('D F jS').' '.$this->thread?->name)
            ->withUnsubscribeLink();
    }

    /** @return array{oneClick: string, page: string}|null */
    protected function unsubscribeUrls(): ?array
    {
        return $this->userUnsubscribeUrls($this->user, EmailPreferences::FORUM);
    }

    protected function clickTrackedUser(): ?User
    {
        return $this->user;
    }

    protected function linkCampaign(): string
    {
        return Utm::ALERT;
    }
}
