<?php

namespace App\Mail;

use App\Mail\Concerns\HasUnsubscribeLink;
use App\Mail\Concerns\TracksEmailClicks;
use App\Models\User;
use App\Services\EmailPreferences;
use App\Services\Utm;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/** News about an event the recipient said they are going to (#2621). */
abstract class AttendingEventMail extends Mailable
{
    use HasUnsubscribeLink;
    use Queueable;
    use SerializesModels;
    use TracksEmailClicks;

    public string $site;

    public string $url;

    public function __construct(public User $user)
    {
        $this->site = (string) config('app.app_name');
        $this->url = url('/').'/';
    }

    protected function compose(string $view, string $subject): static
    {
        return $this->markdown($view)
            ->from((string) config('app.noreplyemail'), $this->site)
            ->subject($this->site.': '.$subject)
            ->withUnsubscribeLink();
    }

    /** @return array{oneClick: string, page: string}|null */
    protected function unsubscribeUrls(): ?array
    {
        return $this->userUnsubscribeUrls($this->user, EmailPreferences::ATTENDING);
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
