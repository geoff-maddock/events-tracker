<?php

namespace Tests\Feature;

use App\Jobs\NotifyAttendees;
use App\Jobs\NotifyAttendeesOfRemoval;
use App\Mail\AttendingEventChanged;
use App\Mail\AttendingEventRemoved;
use App\Mail\DailyReminder;
use App\Models\Entity;
use App\Models\Event;
use App\Models\EventResponse;
use App\Models\Profile;
use App\Models\ResponseType;
use App\Models\User;
use App\Models\UserStatus;
use App\Models\Visibility;
use App\Services\AttendeeNotifier;
use App\Services\EmailPreferences;
use App\Services\EventWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * People going to an upcoming event are emailed when it is moved, cancelled or
 * removed (#2621).
 */
class AttendeeNotifierTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private User $editor;

    private Event $event;

    private User $attendee;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();

        $this->editor = $this->member();
        $this->attendee = $this->member();
        $this->event = Event::factory()->create([
            'name' => 'Basement Show',
            'start_at' => now()->addDays(5)->setTime(20, 0),
            'visibility_id' => Visibility::VISIBILITY_PUBLIC,
            'created_by' => $this->editor->id,
            'updated_by' => $this->editor->id,
            'cancelled_at' => null,
        ]);
        $this->attend($this->attendee);
    }

    /** @param array<string, mixed> $user */
    private function member(array $user = [], int $setting = 1): User
    {
        $member = User::factory()->create($user + ['user_status_id' => UserStatus::ACTIVE, 'email_verified_at' => now()]);
        $member->profile()->delete();
        Profile::factory()->create(['user_id' => $member->id, 'setting_attending_update' => $setting]);

        return $member->fresh();
    }

    private function attend(User $user, ?Event $event = null): void
    {
        EventResponse::create([
            'event_id' => ($event ?? $this->event)->id,
            'user_id' => $user->id,
            'response_type_id' => ResponseType::ATTENDING,
        ]);
    }

    /** @param array<string, mixed> $input */
    private function patchEvent(array $input, ?User $by = null): void
    {
        app(EventWriter::class)->patch($this->event->fresh(), $by ?? $this->editor, $input);
    }

    /** Run the waiting jobs, as the worker would after the delay. */
    private function runQueued(): void
    {
        Queue::pushed(NotifyAttendees::class)->each(fn (NotifyAttendees $job) => $job->handle(app(AttendeeNotifier::class)));
        Queue::pushed(NotifyAttendeesOfRemoval::class)->each(fn (NotifyAttendeesOfRemoval $job) => $job->handle(app(AttendeeNotifier::class)));
    }

    public function test_a_moved_event_emails_its_attendee_the_old_and_new_date(): void
    {
        $was = $this->event->start_at->format('l F jS Y, g:i A');
        $new = now()->addDays(9)->setTime(21, 30);

        $this->patchEvent(['start_at' => $new->format('Y-m-d H:i:s')]);

        Mail::assertSent(AttendingEventChanged::class, 1);
        Mail::assertSent(AttendingEventChanged::class, function (AttendingEventChanged $mail) use ($was, $new) {
            $mail->assertHasSubject(config('app.app_name').': New date or time - Basement Show');
            $mail->assertSeeInHtml($was);
            $mail->assertSeeInHtml($new->format('l F jS Y, g:i A'));

            return $mail->hasTo($this->attendee->email);
        });
    }

    public function test_a_new_venue_names_both_venues(): void
    {
        $old = Entity::factory()->create(['name' => 'Old Hall']);
        $new = Entity::factory()->create(['name' => 'New Hall']);
        $this->event->update(['venue_id' => $old->id]);

        $this->patchEvent(['venue_id' => $new->id]);

        Mail::assertSent(AttendingEventChanged::class, function (AttendingEventChanged $mail) {
            $mail->assertHasSubject(config('app.app_name').': New venue - Basement Show');
            $mail->assertSeeInHtml('New Hall');
            $mail->assertSeeInHtml('was Old Hall');

            return true;
        });
    }

    public function test_either_way_of_cancelling_sends_the_cancellation(): void
    {
        $this->patchEvent(['cancelled_at' => now()->format('Y-m-d H:i:s')]);
        $this->assertCancelledMails(1);

        // the second marker on an event that is already off is no news
        $this->patchEvent(['visibility_id' => Visibility::VISIBILITY_CANCELLED]);
        $this->assertCancelledMails(1);

        $this->event->fresh()->update(['cancelled_at' => null, 'visibility_id' => Visibility::VISIBILITY_PUBLIC]);
        $this->patchEvent(['visibility_id' => Visibility::VISIBILITY_CANCELLED]);
        $this->assertCancelledMails(2);
    }

    private function assertCancelledMails(int $count): void
    {
        $this->assertCount($count, Mail::sent(AttendingEventChanged::class, function (AttendingEventChanged $mail) {
            $mail->assertSeeInHtml('has been cancelled');

            return $mail->hasTo($this->attendee->email);
        }));
    }

    public function test_an_event_put_back_on_says_so(): void
    {
        $this->event->update(['cancelled_at' => now()]);

        $this->patchEvent(['cancelled_at' => null]);

        Mail::assertSent(AttendingEventChanged::class, function (AttendingEventChanged $mail) {
            $mail->assertSeeInHtml('is now back on');

            return true;
        });
    }

    public function test_other_edits_and_past_events_send_nothing(): void
    {
        $this->patchEvent(['name' => 'Attic Show', 'door_price' => 12]);

        $this->event->update(['start_at' => now()->subDays(3)]);
        $this->patchEvent(['start_at' => now()->subDays(2)->format('Y-m-d H:i:s')]);
        $this->patchEvent(['cancelled_at' => now()->format('Y-m-d H:i:s')]);

        Mail::assertNothingSent();
    }

    public function test_adding_a_date_to_a_run_sends_nothing_and_dropping_one_does(): void
    {
        $extra = [['start_at' => now()->addDays(7)->setTime(20, 0)->format('Y-m-d H:i:s')]];

        app(EventWriter::class)->patch($this->event->fresh(), $this->editor, [], showings: $extra);
        Mail::assertNothingSent();

        app(EventWriter::class)->patch($this->event->fresh(), $this->editor, [], showings: []);
        Mail::assertSent(AttendingEventChanged::class, 1);
    }

    public function test_several_quick_edits_make_one_delayed_email_with_the_first_and_last_details(): void
    {
        Queue::fake([NotifyAttendees::class]);
        $was = $this->event->start_at->format('l F jS Y');

        $this->patchEvent(['start_at' => now()->addDays(8)->format('Y-m-d H:i:s')]);
        $this->patchEvent(['start_at' => now()->addDays(12)->format('Y-m-d H:i:s')]);

        Queue::assertPushed(NotifyAttendees::class, 1);
        $this->assertTrue(Queue::pushed(NotifyAttendees::class)->first()->delay->isFuture());

        $this->runQueued();

        Mail::assertSent(AttendingEventChanged::class, 1);
        Mail::assertSent(AttendingEventChanged::class, function (AttendingEventChanged $mail) use ($was) {
            $mail->assertSeeInHtml($was);
            $mail->assertSeeInHtml(now()->addDays(12)->format('l F jS Y'));
            $mail->assertDontSeeInHtml(now()->addDays(8)->format('l F jS Y'));

            return true;
        });
    }

    public function test_an_edit_undone_before_the_email_goes_out_sends_nothing(): void
    {
        Queue::fake([NotifyAttendees::class]);
        $start = $this->event->start_at->format('Y-m-d H:i:s');

        $this->patchEvent(['start_at' => now()->addDays(8)->format('Y-m-d H:i:s')]);
        $this->patchEvent(['start_at' => $start]);
        $this->runQueued();

        Mail::assertNothingSent();
    }

    public function test_a_date_that_begins_while_the_email_waits_does_not_count_as_moved(): void
    {
        Queue::fake([NotifyAttendees::class]);
        $this->event->update(['start_at' => now()->addMinutes(5)]);

        $this->patchEvent(['cancelled_at' => now()->format('Y-m-d H:i:s')]);
        $this->travel(10)->minutes();
        $this->runQueued();

        $this->assertCancelledMails(1);
    }

    public function test_only_those_who_should_hear_are_emailed(): void
    {
        $this->attend($this->editor);
        $this->attend($this->member(setting: 0));
        $this->attend($this->member(['user_status_id' => UserStatus::SUSPENDED]));
        $this->attend($this->member(['email_verified_at' => null]));

        $this->patchEvent(['start_at' => now()->addDays(9)->format('Y-m-d H:i:s')]);

        Mail::assertSent(AttendingEventChanged::class, 1);
        Mail::assertSent(AttendingEventChanged::class, fn ($mail) => $mail->hasTo($this->attendee->email));
    }

    public function test_an_editor_hears_of_what_someone_else_changed_after_them(): void
    {
        Queue::fake([NotifyAttendees::class]);
        $this->attend($this->editor);

        $this->patchEvent(['start_at' => now()->addDays(9)->format('Y-m-d H:i:s')]);
        $this->patchEvent(['cancelled_at' => now()->format('Y-m-d H:i:s')], $this->member());
        $this->runQueued();

        Mail::assertSent(AttendingEventChanged::class, fn ($mail) => $mail->hasTo($this->editor->email));
    }

    public function test_someone_who_said_theyre_going_after_the_change_is_not_emailed(): void
    {
        Queue::fake([NotifyAttendees::class]);
        $this->patchEvent(['start_at' => now()->addDays(9)->format('Y-m-d H:i:s')]);

        $this->travel(2)->minutes();
        $late = $this->member();
        $this->attend($late);
        $this->runQueued();

        Mail::assertSent(AttendingEventChanged::class, 1);
        Mail::assertNotSent(AttendingEventChanged::class, fn ($mail) => $mail->hasTo($late->email));
    }

    public function test_an_event_made_private_is_not_described_to_people_who_cannot_see_it(): void
    {
        $this->patchEvent([
            'start_at' => now()->addDays(9)->format('Y-m-d H:i:s'),
            'visibility_id' => Visibility::VISIBILITY_PRIVATE,
        ]);
        Mail::assertNothingSent();

        $this->patchEvent(['cancelled_at' => now()->format('Y-m-d H:i:s')]);
        $this->assertCancelledMails(1);
    }

    public function test_deleting_an_event_tells_who_was_going(): void
    {
        $this->attend($this->editor);

        $this->actingAs($this->editor)->delete(route('events.destroy', ['event' => $this->event->id]))->assertRedirect();

        $this->assertNull(Event::find($this->event->id));
        Mail::assertSent(AttendingEventRemoved::class, 1);
        Mail::assertSent(AttendingEventRemoved::class, function (AttendingEventRemoved $mail) {
            $mail->assertHasSubject(config('app.app_name').': Removed - Basement Show');
            $mail->assertSeeInHtml('It may have been cancelled');

            return $mail->hasTo($this->attendee->email);
        });
    }

    public function test_deleting_by_the_api_tells_who_was_going(): void
    {
        $this->actingAs($this->editor)->deleteJson("/api/events/{$this->event->id}")->assertNoContent();

        Mail::assertSent(AttendingEventRemoved::class, 1);
    }

    public function test_deleting_a_cancelled_event_sends_nothing_once_the_cancellation_has_gone_out(): void
    {
        Queue::fake([NotifyAttendees::class]);
        $this->patchEvent(['cancelled_at' => now()->format('Y-m-d H:i:s')]);

        $this->travel(NotifyAttendees::WAIT_MINUTES + 1)->minutes();
        app(EventWriter::class)->delete($this->event->fresh(), $this->editor);

        Mail::assertNotSent(AttendingEventRemoved::class);
    }

    public function test_deleting_an_event_just_cancelled_still_reaches_its_attendee(): void
    {
        Queue::fake([NotifyAttendees::class]);
        $this->patchEvent(['cancelled_at' => now()->format('Y-m-d H:i:s')]);

        app(EventWriter::class)->delete($this->event->fresh(), $this->editor);
        $this->runQueued();

        Mail::assertSent(AttendingEventRemoved::class, 1);
        Mail::assertNotSent(AttendingEventChanged::class);
    }

    public function test_the_unsubscribe_link_turns_off_only_this_email(): void
    {
        $this->get(EmailPreferences::unsubscribeUrl($this->attendee, EmailPreferences::ATTENDING))->assertOk();

        $profile = $this->attendee->profile->fresh();
        $this->assertSame(0, (int) $profile->setting_attending_update);
        $this->assertSame(1, (int) $profile->setting_weekly_update);

        $this->patchEvent(['cancelled_at' => now()->format('Y-m-d H:i:s')]);
        Mail::assertNothingSent();
    }

    public function test_the_setting_starts_on(): void
    {
        $user = User::factory()->create();
        $user->profile()->delete();
        DB::table('profiles')->insert(['user_id' => $user->id]);

        $this->assertTrue(EmailPreferences::wants($user->fresh(), EmailPreferences::ATTENDING));
    }

    public function test_the_daily_reminder_marks_an_event_cancelled_by_its_visibility(): void
    {
        $this->event->update(['start_at' => now()->setTime(23, 30), 'visibility_id' => Visibility::VISIBILITY_CANCELLED]);
        $this->attendee->profile->update(['setting_daily_update' => 1]);

        Artisan::call('notify');

        Mail::assertSent(DailyReminder::class, function (DailyReminder $mail) {
            $mail->assertSeeInHtml('(CANCELLED)');
            $mail->assertSeeInHtml('This event was cancelled.');

            return $mail->hasTo($this->attendee->email);
        });
    }
}
