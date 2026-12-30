<?php

namespace App\Services;

use App\Jobs\NotifyAttendees;
use App\Jobs\NotifyAttendeesOfRemoval;
use App\Mail\AttendingEventChanged;
use App\Mail\AttendingEventRemoved;
use App\Models\Event;
use App\Models\User;
use App\Models\UserStatus;
use Illuminate\Contracts\Mail\Mailable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Tells the people going to an upcoming event that it was moved, cancelled, put
 * back on, or removed from the site (#2621).
 *
 * EventWriter takes a snapshot before a change and calls changed() after it. The
 * email waits a few minutes (NotifyAttendees), then compares that snapshot with
 * the event as it is by then, so several quick edits make one email and an edit
 * that was undone makes none.
 */
class AttendeeNotifier
{
    /** The event as stored, or null when nobody would hear about a change to it. */
    public function snapshot(Event $event): ?EventSnapshot
    {
        // read afresh: loading relations on the event being changed would leave its old venue on it
        $stored = Event::find($event->id);
        if (!$stored) {
            return null;
        }

        $snapshot = EventSnapshot::of($stored);

        return $snapshot->isUpcoming() && $stored->attendees()->exists() ? $snapshot : null;
    }

    /** Queue the email if what was just saved is news to the people going. */
    public function changed(Event $event, ?EventSnapshot $before, User $editor): void
    {
        $stored = $before ? Event::find($event->id) : null;

        if ($before && $stored && $before->differsFrom(EventSnapshot::of($stored, $before->since))) {
            NotifyAttendees::dispatch($event->id, $before, $editor->id);
        }
    }

    /**
     * Call before deleting the event: its RSVPs go with it, so the job is given
     * who they were. A cancelled event's attendees have been told already, unless
     * it was changed so recently that the email about it is still waiting.
     */
    public function removing(Event $event, User $editor): void
    {
        $snapshot = $this->snapshot($event);
        $toldAlready = $event->isCancelled()
            && !$event->updated_at?->gt(now()->subMinutes(NotifyAttendees::WAIT_MINUTES));

        if (!$snapshot || $toldAlready) {
            return;
        }

        $ids = User::whereIn('id', $event->attendees()->pluck('users.id'))->get()
            ->filter(fn (User $user): bool => $user->id !== $editor->id && $event->isVisibleTo($user))
            ->pluck('id')->values()->all();

        if ($ids !== []) {
            NotifyAttendeesOfRemoval::dispatch($event->name, $snapshot, $ids);
        }
    }

    public function sendChange(int $eventId, EventSnapshot $before, int $editorId): void
    {
        // gone by now: removing() has written to its attendees
        $event = Event::find($eventId);
        if (!$event) {
            return;
        }

        $now = EventSnapshot::of($event, $before->since);
        if (!$before->differsFrom($now)) {
            return;
        }

        // the editor knows, unless someone else has changed the event since
        $skip = (int) $event->updated_by === $editorId ? $editorId : null;

        // whoever said they're going after the change saw the new details
        $attendees = $event->attendees()
            ->where(fn (Builder $query) => $query
                ->whereNull('event_responses.created_at')
                ->orWhere('event_responses.created_at', '<=', $before->since));

        $recipients = $this->reachable($attendees->get()->pluck('id')->all())
            ->filter(fn (User $user): bool => $user->id !== $skip
                && ($now->cancelled || $event->isVisibleTo($user)));

        $this->send($recipients, fn (User $user) => new AttendingEventChanged($user, $event, $before, $now), ['event_id' => $event->id]);
    }

    /** @param array<int, int> $userIds */
    public function sendRemoval(string $name, EventSnapshot $was, array $userIds): void
    {
        $this->send($this->reachable($userIds), fn (User $user) => new AttendingEventRemoved($user, $name, $was), ['event' => $name]);
    }

    /**
     * Active accounts with a verified address that haven't turned this email
     * off, as for the digests. Suppressed addresses are dropped when it is sent.
     *
     * @param array<int, int> $userIds
     *
     * @return Collection<int, User>
     */
    private function reachable(array $userIds): Collection
    {
        return User::with('profile')
            ->whereIn('id', $userIds)
            ->where('user_status_id', UserStatus::ACTIVE)
            ->whereNotNull('email_verified_at')
            ->get()
            ->filter(fn (User $user): bool => EmailPreferences::wants($user, EmailPreferences::ATTENDING))
            ->toBase();
    }

    /**
     * @param Collection<int, User>    $users
     * @param callable(User): Mailable $mail
     * @param array<string, mixed>     $context
     */
    private function send(Collection $users, callable $mail, array $context): void
    {
        $mailer = new BestEffortMailer();

        foreach ($users as $user) {
            $mailer->send($user->email, $mail($user), $context + ['user_id' => $user->id]);
        }

        $mailer->logSummary('AttendeeNotifier', $context);
    }
}
