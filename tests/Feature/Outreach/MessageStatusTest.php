<?php

namespace Tests\Feature\Outreach;

use App\Models\Contact;
use App\Models\EmailOptOut;
use App\Models\Entity;
use App\Models\EntityOutreach;
use App\Models\EntityStatus;
use App\Models\OutreachMessage;
use App\Models\User;
use App\Models\UserStatus;
use App\Services\EntitySummaryResult;
use App\Services\EntityUpdateSummarySender;
use App\Services\Outreach\MessageStatus;
use App\Services\Outreach\OutreachQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class MessageStatusTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function setUp(): void
    {
        parent::setUp();
        $this->withExceptionHandling();
        Mail::fake();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function admin(): User
    {
        $user = User::factory()->create(['user_status_id' => UserStatus::ACTIVE]);
        $user->assignGroup('admin');

        return $user;
    }

    private function page(string $name = 'Spirit Hall', string $email = 'booking@spirit.test', bool $held = false, int $status = EntityStatus::ACTIVE): Entity
    {
        $entity = Entity::factory()->create([
            'name' => $name,
            'entity_status_id' => $status,
            'instagram_username' => 'spiritpgh',
        ]);
        $entity->syncOwners([]);
        $this->contact($entity, $email, $held);

        return $entity;
    }

    private function contact(Entity $entity, string $email, bool $held): Contact
    {
        $contact = Contact::create(['name' => 'Booking', 'email' => $email, 'type' => 'Email']);
        $contact->auto_mail_hold = $held;
        $contact->save();
        $entity->contacts()->attach($contact->id);

        return $contact;
    }

    private function message(Entity $entity, array $attrs = []): OutreachMessage
    {
        return OutreachMessage::factory()->create(array_merge([
            'entity_id' => $entity->id,
            'channel' => 'email',
            'address' => 'booking@spirit.test',
            'status' => OutreachMessage::STATUS_SENT,
            'sent_at' => now()->subDays(3),
        ], $attrs));
    }

    /** @return list<int> */
    private function todoIds(): array
    {
        return app(OutreachQueue::class)->todo()->pluck('entities.id')->all();
    }

    #[Test]
    public function replied_by_hand_releases_the_hold(): void
    {
        $entity = $this->page(held: true);
        // another of its contacts, not the one written to: the owner engaged, so all are released
        $other = $this->contact($entity, 'other@spirit.test', true);
        $message = $this->message($entity);

        $this->actingAs($this->admin())
            ->patch(route('outreach.messages.update', $message), ['status' => 'replied', 'notes' => 'They wrote back'])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $message->refresh();
        $this->assertSame(OutreachMessage::STATUS_REPLIED, $message->status);
        $this->assertNotNull($message->status_changed_at);
        $this->assertSame(0, $entity->contacts()->where('auto_mail_hold', true)->count());
        $this->assertFalse($other->refresh()->auto_mail_hold);
    }

    #[Test]
    public function replied_not_by_hand_keeps_the_hold(): void
    {
        $entity = $this->page(held: true);
        $message = $this->message($entity);

        app(MessageStatus::class)->set($message, OutreachMessage::STATUS_REPLIED, null, false);

        $this->assertSame(OutreachMessage::STATUS_REPLIED, $message->refresh()->status);
        $this->assertSame(1, $entity->contacts()->where('auto_mail_hold', true)->count());

        // claimed releases it whoever sets it
        app(MessageStatus::class)->set($message, OutreachMessage::STATUS_CLAIMED, null, false);
        $this->assertSame(0, $entity->contacts()->where('auto_mail_hold', true)->count());
    }

    #[Test]
    public function draft_is_not_a_status_to_set(): void
    {
        $message = $this->message($this->page());

        $this->expectException(\InvalidArgumentException::class);
        app(MessageStatus::class)->set($message, OutreachMessage::STATUS_DRAFT, null);
    }

    #[Test]
    public function declined_from_instagram_hides_the_entity_and_stops_notify_entities_for_its_email_contact(): void
    {
        Carbon::setTestNow('2026-12-10 12:00:00');
        $entity = $this->page();
        $this->page('Other Hall', 'other@hall.test');
        $message = $this->message($entity, ['channel' => 'instagram', 'address' => 'spiritpgh', 'sent_at' => now()->subDays(20)]);

        $this->actingAs($this->admin())
            ->patch(route('outreach.messages.update', $message), ['status' => 'declined'])
            ->assertSessionHasNoErrors();

        $outreach = EntityOutreach::query()->where('entity_id', $entity->id)->sole();
        $this->assertNotNull($outreach->do_not_contact_at);
        $this->assertSame('Declined (instagram spiritpgh, 10 Dec 2026)', $outreach->do_not_contact_note);
        // an Instagram decline has no address to opt out
        $this->assertFalse(EmailOptOut::isOptedOut('booking@spirit.test', EmailOptOut::LIST_ENTITY_CONTACT));

        $message->update(['status' => OutreachMessage::STATUS_SENT]);
        $this->assertNotContains($entity->id, $this->todoIds());
        $this->assertSame(0, app(OutreachQueue::class)->followUps()->where('entity_id', $entity->id)->count());

        $this->artisan('notifyEntities', ['--dry-run' => true, '--skip-activity-check' => true])
            ->expectsOutputToContain('other@hall.test')
            ->doesntExpectOutputToContain('booking@spirit.test')
            ->assertExitCode(0);
    }

    #[Test]
    public function a_declined_page_gets_no_update_summary_and_is_left_off_the_instagram_list(): void
    {
        config()->set('app.admin', 'admin@example.com');
        $entity = $this->page();
        app(MessageStatus::class)->set($this->message($entity, ['channel' => 'instagram', 'address' => 'spiritpgh']), OutreachMessage::STATUS_DECLINED, null);

        $result = app(EntityUpdateSummarySender::class)->send($entity);
        $this->assertSame(EntitySummaryResult::OPTED_OUT, $result->outcome);
        $this->assertSame('booking@spirit.test', $result->email);

        $gram = Entity::factory()->create(['name' => 'Declined Gram', 'instagram_username' => 'declinedgram']);
        EntityOutreach::for($gram)->update(['do_not_contact_at' => now()]);
        $plain = Entity::factory()->create(['name' => 'Plain Gram', 'instagram_username' => 'plaingram']);

        $this->artisan('notifyEntities', ['--skip-activity-check' => true])->assertExitCode(0);

        Mail::assertSent(\App\Mail\EntityOutreachAdminSummary::class, function ($mail) use ($gram, $plain) {
            $ids = $mail->instagramEntities->pluck('id');

            return $ids->contains($plain->id) && !$ids->contains($gram->id);
        });
        Mail::assertNotSent(\App\Mail\EntityReminder::class, fn ($mail) => $mail->hasTo('booking@spirit.test'));
        Mail::assertNotSent(\App\Mail\EntityUpdateSummary::class);
    }

    #[Test]
    public function declined_email_opts_the_address_out(): void
    {
        $entity = $this->page();
        $message = $this->message($entity, ['address' => 'Booking@Spirit.test']);

        $this->actingAs($this->admin())
            ->patch(route('outreach.messages.update', $message), ['status' => 'declined'])
            ->assertSessionHasNoErrors();

        $this->assertTrue(EmailOptOut::isOptedOut('booking@spirit.test', EmailOptOut::LIST_ENTITY_CONTACT));
        $this->assertNotNull(EntityOutreach::query()->where('entity_id', $entity->id)->value('do_not_contact_at'));
    }

    #[Test]
    public function allow_contact_again_clears_the_flag_but_not_the_opt_out(): void
    {
        $entity = $this->page();
        $admin = $this->admin();
        app(MessageStatus::class)->set($this->message($entity), OutreachMessage::STATUS_DECLINED, $admin);

        $this->actingAs($admin)
            ->get(route('outreach.entities.show', ['entity' => $entity->slug]))
            ->assertOk()
            ->assertSee('Do not contact')
            ->assertSee('Allow contact again')
            ->assertSee(route('outreach.entities.allow-contact', ['entity' => $entity->slug]), false);

        $this->actingAs($admin)
            ->post(route('outreach.entities.allow-contact', ['entity' => $entity->slug]))
            ->assertRedirect(route('outreach.entities.show', ['entity' => $entity->slug]));

        $outreach = EntityOutreach::query()->where('entity_id', $entity->id)->sole();
        $this->assertNull($outreach->do_not_contact_at);
        $this->assertNull($outreach->do_not_contact_note);
        $this->assertTrue(EmailOptOut::isOptedOut('booking@spirit.test', EmailOptOut::LIST_ENTITY_CONTACT));

        $this->actingAs($admin)
            ->get(route('outreach.entities.show', ['entity' => $entity->slug]))
            ->assertDontSee('Allow contact again')
            ->assertSee('Prepare');
    }

    #[Test]
    public function editing_the_notes_of_a_declined_message_after_allow_contact_does_not_decline_again(): void
    {
        $entity = $this->page();
        $admin = $this->admin();
        $message = $this->message($entity);

        $this->actingAs($admin)
            ->patch(route('outreach.messages.update', $message), ['status' => 'declined'])
            ->assertSessionHasNoErrors();
        $this->actingAs($admin)
            ->post(route('outreach.entities.allow-contact', ['entity' => $entity->slug]))
            ->assertRedirect();
        // removed by hand here only to show that no second opt-out is made below
        EmailOptOut::query()->delete();
        $changed = $message->refresh()->status_changed_at;

        Carbon::setTestNow(now()->addDay());
        $this->actingAs($admin)
            ->patch(route('outreach.messages.update', $message), ['status' => 'declined', 'notes' => 'Said no on the phone'])
            ->assertSessionHasNoErrors();

        $message->refresh();
        $this->assertSame('Said no on the phone', $message->notes);
        $this->assertSame(OutreachMessage::STATUS_DECLINED, $message->status);
        $this->assertTrue($changed->equalTo($message->status_changed_at));
        $outreach = EntityOutreach::query()->where('entity_id', $entity->id)->sole();
        $this->assertNull($outreach->do_not_contact_at);
        $this->assertNull($outreach->do_not_contact_note);
        $this->assertSame(0, EmailOptOut::query()->count());
    }

    #[Test]
    public function saving_replied_again_by_hand_releases_a_hold_set_since(): void
    {
        $entity = $this->page(held: true);
        $contact = Contact::query()->whereKey($entity->contacts()->pluck('contacts.id'))->firstOrFail();
        $admin = $this->admin();
        $message = $this->message($entity);

        $this->actingAs($admin)
            ->patch(route('outreach.messages.update', $message), ['status' => 'replied'])
            ->assertSessionHasNoErrors();
        $this->assertFalse($contact->refresh()->auto_mail_hold);
        $changedAt = $message->refresh()->status_changed_at;

        $contact->auto_mail_hold = true;
        $contact->save();
        $this->travel(1)->hours();

        // an admin saving "Replied" says the owner got in touch: the hold goes,
        // though the status itself is unchanged and is not written again
        $this->actingAs($admin)
            ->patch(route('outreach.messages.update', $message), ['status' => 'replied', 'notes' => 'Booked a show'])
            ->assertSessionHasNoErrors();

        $message->refresh();
        $this->assertSame('Booked a show', $message->notes);
        $this->assertFalse($contact->refresh()->auto_mail_hold);
        $this->assertTrue($changedAt->equalTo($message->status_changed_at));
    }

    #[Test]
    public function replied_by_the_app_then_by_hand_releases_the_hold(): void
    {
        $entity = $this->page(held: true);
        $message = $this->message($entity);

        app(MessageStatus::class)->set($message, OutreachMessage::STATUS_REPLIED, null, false);
        $this->assertSame(1, $entity->contacts()->where('auto_mail_hold', true)->count());

        app(MessageStatus::class)->set($message, OutreachMessage::STATUS_UPDATED, null, false);
        app(MessageStatus::class)->set($message, OutreachMessage::STATUS_UPDATED, null, false);
        $this->assertSame(1, $entity->contacts()->where('auto_mail_hold', true)->count());

        app(MessageStatus::class)->set($message->refresh(), OutreachMessage::STATUS_UPDATED, $this->admin());
        $this->assertSame(0, $entity->contacts()->where('auto_mail_hold', true)->count());
    }

    #[Test]
    public function the_status_form_asks_before_declining(): void
    {
        $this->message($this->page());

        $this->actingAs($this->admin())
            ->get(route('outreach.log'))
            ->assertOk()
            ->assertSee('data-outreach-decline-confirm=', false)
            ->assertSee('data-outreach-status="sent"', false)
            ->assertSee('data-confirm-button="Decline"', false);
    }

    #[Test]
    public function allow_contact_again_404s_for_an_unlisted_page(): void
    {
        $entity = $this->page(status: EntityStatus::UNLISTED);
        EntityOutreach::for($entity)->update(['do_not_contact_at' => now()]);

        $this->actingAs($this->admin())
            ->post(route('outreach.entities.allow-contact', ['entity' => $entity->slug]))
            ->assertNotFound();

        $this->assertNotNull(EntityOutreach::query()->where('entity_id', $entity->id)->value('do_not_contact_at'));
    }

    #[Test]
    public function no_response_does_not_return_the_entity_to_the_todo_list(): void
    {
        $entity = $this->page();
        $message = $this->message($entity);

        $this->actingAs($this->admin())
            ->patch(route('outreach.messages.update', $message), ['status' => 'no_response'])
            ->assertSessionHasNoErrors();

        $this->assertSame(OutreachMessage::STATUS_NO_RESPONSE, $message->refresh()->status);
        $this->assertNotContains($entity->id, $this->todoIds());
        $this->assertNull(EntityOutreach::query()->where('entity_id', $entity->id)->value('do_not_contact_at'));
    }

    #[Test]
    public function log_filter_claimed_updated_matches_both(): void
    {
        $entity = $this->page();
        $this->message($entity, ['address' => 'claimed@log.test', 'status' => OutreachMessage::STATUS_CLAIMED]);
        $this->message($entity, ['address' => 'updated@log.test', 'status' => OutreachMessage::STATUS_UPDATED]);
        $this->message($entity, ['address' => 'replied@log.test', 'status' => OutreachMessage::STATUS_REPLIED]);
        $this->message($entity, ['channel' => 'instagram', 'address' => 'gramclaimed', 'status' => OutreachMessage::STATUS_CLAIMED]);
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get(route('outreach.log', ['status' => 'claimed_updated']))
            ->assertOk()
            ->assertSee('claimed@log.test')
            ->assertSee('updated@log.test')
            ->assertSee('gramclaimed')
            ->assertDontSee('replied@log.test');

        $this->actingAs($admin)
            ->get(route('outreach.log', ['status' => 'claimed_updated', 'channel' => 'instagram']))
            ->assertOk()
            ->assertSee('gramclaimed')
            ->assertDontSee('claimed@log.test');

        $this->actingAs($admin)
            ->get(route('outreach.log', ['status' => 'replied']))
            ->assertSee('replied@log.test')
            ->assertDontSee('updated@log.test');

        // an unknown status is ignored
        $this->actingAs($admin)
            ->get(route('outreach.log', ['status' => 'nonsense', 'channel' => ['x']]))
            ->assertOk()
            ->assertSee('replied@log.test');
    }

    #[Test]
    public function log_leaves_out_unlisted_pages_and_shows_drafts_without_the_form(): void
    {
        $hidden = $this->page('Hidden Hall', 'hidden@hall.test', status: EntityStatus::UNLISTED);
        $this->message($hidden, ['address' => 'hidden@hall.test']);
        $entity = $this->page();
        $draft = $this->message($entity, ['address' => 'draft@log.test', 'status' => OutreachMessage::STATUS_DRAFT, 'sent_at' => null]);

        $this->actingAs($this->admin())
            ->get(route('outreach.log'))
            ->assertOk()
            ->assertDontSee('hidden@hall.test')
            ->assertSee('draft@log.test')
            ->assertDontSee(route('outreach.messages.update', $draft), false)
            ->assertSee(route('outreach.entities.show', ['entity' => $entity->slug]), false);
    }

    #[Test]
    public function status_and_notes_can_be_edited_from_the_log(): void
    {
        $entity = $this->page();
        $message = $this->message($entity);
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get(route('outreach.log'))
            ->assertOk()
            ->assertSee(route('outreach.messages.update', $message), false);

        $this->actingAs($admin)
            ->from(route('outreach.log'))
            ->patch(route('outreach.messages.update', $message), ['status' => 'no_response', 'notes' => 'Tried twice'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('outreach.log'));

        $message->refresh();
        $this->assertSame(OutreachMessage::STATUS_NO_RESPONSE, $message->status);
        $this->assertSame('Tried twice', $message->notes);

        $this->actingAs($admin)->get(route('outreach.log'))->assertSee('Tried twice');

        // notes alone, status unchanged, keeps status_changed_at
        $changed = $message->status_changed_at;
        Carbon::setTestNow(now()->addHour());
        $this->actingAs($admin)
            ->patch(route('outreach.messages.update', $message), ['status' => 'no_response', 'notes' => ''])
            ->assertSessionHasNoErrors();
        $message->refresh();
        $this->assertNull($message->notes);
        $this->assertTrue($changed->equalTo($message->status_changed_at));

        $this->actingAs($admin)
            ->patch(route('outreach.messages.update', $message), ['status' => 'draft'])
            ->assertSessionHasErrors('status');
        $this->actingAs($admin)
            ->patch(route('outreach.messages.update', $message), ['status' => 'sent', 'notes' => str_repeat('x', 2001)])
            ->assertSessionHasErrors('notes');
        $this->assertSame(OutreachMessage::STATUS_NO_RESPONSE, $message->refresh()->status);
    }

    #[Test]
    public function a_draft_cannot_be_given_a_status_from_the_log(): void
    {
        $message = $this->message($this->page(), ['status' => OutreachMessage::STATUS_DRAFT, 'sent_at' => null]);

        $this->actingAs($this->admin())
            ->patch(route('outreach.messages.update', $message), ['status' => 'replied'])
            ->assertStatus(422);

        $this->assertSame(OutreachMessage::STATUS_DRAFT, $message->refresh()->status);
    }

    #[Test]
    public function non_admin_gets_403(): void
    {
        $user = User::factory()->create(['user_status_id' => UserStatus::ACTIVE]);
        $entity = $this->page();
        $message = $this->message($entity);
        EntityOutreach::for($entity)->update(['do_not_contact_at' => now()]);

        $this->actingAs($user)->get(route('outreach.log'))->assertForbidden();
        $this->actingAs($user)->get(route('outreach.follow-ups'))->assertForbidden();
        $this->actingAs($user)->patch(route('outreach.messages.update', $message), ['status' => 'replied'])->assertForbidden();
        $this->actingAs($user)->post(route('outreach.entities.allow-contact', ['entity' => $entity->slug]))->assertForbidden();

        $this->assertSame(OutreachMessage::STATUS_SENT, $message->refresh()->status);
        $this->assertNotNull(EntityOutreach::query()->where('entity_id', $entity->id)->value('do_not_contact_at'));
    }
}
