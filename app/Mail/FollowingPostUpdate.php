<?php

namespace App\Mail;

use App\Mail\Concerns\HasUnsubscribeLink;
use App\Mail\Concerns\TracksEmailClicks;
use App\Models\Post;
use App\Models\Tag;
use App\Models\Thread;
use App\Models\User;
use App\Services\EmailPreferences;
use App\Services\Utm;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class FollowingPostUpdate extends Mailable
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

    public ?Post $post;

    public ?Tag $tag;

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
        ?User $user,
        ?Thread $thread,
        ?Post $post,
        ?Tag $tag = null
    ) {
        $this->url = $url;
        $this->site = $site;
        $this->admin_email = $admin_email;
        $this->reply_email = $reply_email;
        $this->user = $user;
        $this->thread = $thread;
        $this->post = $post;
        $this->tag = $tag;
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        $dt = Carbon::now();

        return $this->markdown('emails.following-post-update-markdown')
            ->from($this->reply_email, $this->site)
            ->subject($this->site.': New post by '.$this->post?->user?->name.' in thread "'.$this->thread?->name.'"')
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
