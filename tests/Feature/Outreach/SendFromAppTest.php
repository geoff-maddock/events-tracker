<?php

namespace Tests\Feature\Outreach;

use App\Models\Contact;
use App\Models\EmailOptOut;
use App\Models\EmailSuppression;
use App\Models\Entity;
use App\Models\EntityOutreach;
use App\Models\EntityStatus;
use App\Models\OutreachMessage;
use App\Models\User;
use App\Models\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

/**
 * The Send button: one email draft mailed from the app through the site's
 * mailer (the array transport here), from the site address with the admin's
 * reply-to, then logged as sent from the app.
 */
class SendFromAppTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function setUp(): void
    {
        parent::setUp();
        $this->withExceptionHandling();
        config([
            'mail.default' => 'array',
            'outreach.mail.from_address' => 'outreach@site.test',
            'outreach.mail.from_name' => 'Geoff at Site',
            'outreach.mail.reply_to' => 'geoff@me.test',
            'outreach.mail.bcc_reply_to' => true,
        ]);
    }

    private function admin(): User
    {
        $user = User::factory()->create(['user_status_id' => UserStatus::ACTIVE]);
        $user->assignGroup('admin');

        return $user;
    }

    private function draft(array $attrs = []): OutreachMessage
    {
        $entity = Entity::factory()->create(['name' => 'Spirit Hall', 'entity_status_id' => EntityStatus::ACTIVE]);
        $entity->syncOwners([]);
        $entity->contacts()->attach(Contact::create(['name' => 'Booking', 'email' => 'booking@spirit.test']));

        return OutreachMessage::factory()->create(array_merge([
            'entity_id' => $entity->id,
            'channel' => OutreachMessage::CHANNEL_EMAIL,
            'address' => 'booking@spirit.test',
            'subject' => 'Your page on the site',
            'body' => "Hi Spirit Hall,\n<b>claim it</b> here: https://site.test/claim/abc\nThanks",
            'status' => OutreachMessage::STATUS_DRAFT,
            'sent_at' => null,
        ], $attrs));
    }

    /** @return list<SentMessage> */
    private function sentMessages(): array
    {
        $transport = app('mailer')->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);

        return array_values($transport->messages()->all());
    }

    private function email(int $index = 0): Email
    {
        $email = $this->sentMessages()[$index]->getOriginalMessage();
        $this->assertInstanceOf(Email::class, $email);

        return $email;
    }

    private function show(OutreachMessage $draft): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->admin())->get(route('outreach.entities.show', ['entity' => $draft->entity->slug]));
    }

    #[Test]
    public function send_mails_the_draft_as_plain_text_and_logs_it_as_sent_from_the_app(): void
    {
        $draft = $this->draft();

        $this->actingAs($this->admin())
            ->post(route('outreach.messages.send', $draft))
            ->assertRedirect(route('outreach.entities.show', ['entity' => $draft->entity->slug]));

        $this->assertCount(1, $this->sentMessages());
        $email = $this->email();
        $this->assertSame('booking@spirit.test', $email->getTo()[0]->getAddress());
        $this->assertSame('outreach@site.test', $email->getFrom()[0]->getAddress());
        $this->assertSame('Geoff at Site', $email->getFrom()[0]->getName());
        $this->assertSame('geoff@me.test', $email->getReplyTo()[0]->getAddress());
        $this->assertSame('geoff@me.test', $email->getBcc()[0]->getAddress());
        $this->assertSame('Your page on the site', $email->getSubject());
        $this->assertNull($email->getHtmlBody());
        $this->assertSame("Hi Spirit Hall,\n<b>claim it</b> here: https://site.test/claim/abc\nThanks", trim((string) $email->getTextBody()));

        $draft->refresh();
        $this->assertSame(OutreachMessage::STATUS_SENT, $draft->status);
        $this->assertSame(OutreachMessage::SENT_VIA_APP, $draft->sent_via);
        $this->assertNotNull($draft->sent_at);
        $this->assertNotEmpty($draft->mail_message_id);
    }

    #[Test]
    public function a_second_click_does_not_send_again(): void
    {
        $draft = $this->draft();
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('outreach.messages.send', $draft))->assertRedirect();
        $this->actingAs($admin)->post(route('outreach.messages.send', $draft))->assertRedirect();

        $this->assertCount(1, $this->sentMessages());
    }

    #[Test]
    public function without_the_bcc_setting_no_copy_is_sent(): void
    {
        config(['outreach.mail.bcc_reply_to' => false]);
        $draft = $this->draft();

        $this->actingAs($this->admin())->post(route('outreach.messages.send', $draft));

        $this->assertSame([], $this->email()->getBcc());
    }

    #[Test]
    public function the_button_shows_only_when_sending_is_set_up(): void
    {
        $draft = $this->draft();
        $this->show($draft)->assertOk()->assertSee('Send email')->assertSee(route('outreach.messages.send', $draft), false);

        config(['outreach.mail.reply_to' => null]);
        $this->show($draft)->assertOk()->assertDontSee('Send email')->assertSee('Open in mail app');

        $this->actingAs($this->admin())->post(route('outreach.messages.send', $draft))->assertRedirect();
        $this->assertSame([], $this->sentMessages());
        $this->assertSame(OutreachMessage::STATUS_DRAFT, $draft->fresh()->status);
    }

    #[Test]
    public function an_instagram_draft_has_no_send_button_and_is_refused(): void
    {
        $draft = $this->draft(['channel' => OutreachMessage::CHANNEL_INSTAGRAM, 'address' => 'spiritpgh', 'subject' => null]);
        $draft->entity->update(['instagram_username' => 'spiritpgh']);

        $this->show($draft)->assertOk()->assertDontSee('Send email');
        $this->actingAs($this->admin())->post(route('outreach.messages.send', $draft))->assertRedirect();

        $this->assertSame([], $this->sentMessages());
        $this->assertSame(OutreachMessage::STATUS_DRAFT, $draft->fresh()->status);
    }

    #[Test]
    public function do_not_contact_set_after_the_draft_stops_the_send(): void
    {
        $draft = $this->draft();
        EntityOutreach::create(['entity_id' => $draft->entity_id, 'do_not_contact_at' => now()]);

        $this->actingAs($this->admin())->post(route('outreach.messages.send', $draft))->assertRedirect();

        $this->assertSame([], $this->sentMessages());
        $this->assertSame(OutreachMessage::STATUS_DRAFT, $draft->fresh()->status);
    }

    #[Test]
    public function an_opted_out_or_suppressed_address_is_not_sent_to(): void
    {
        $draft = $this->draft();
        EmailOptOut::optOut('booking@spirit.test', EmailOptOut::LIST_ENTITY_CONTACT);
        $this->actingAs($this->admin())->post(route('outreach.messages.send', $draft))->assertRedirect();

        $other = $this->draft(['address' => 'booking@spirit.test']);
        EmailOptOut::query()->delete();
        EmailSuppression::suppress('booking@spirit.test', 'bounce', 'test');
        $this->actingAs($this->admin())->post(route('outreach.messages.send', $other))->assertRedirect();

        $this->assertSame([], $this->sentMessages());
        $this->assertSame(OutreachMessage::STATUS_DRAFT, $draft->fresh()->status);
        $this->assertSame(OutreachMessage::STATUS_DRAFT, $other->fresh()->status);
    }

    #[Test]
    public function an_address_no_longer_on_the_page_is_refused(): void
    {
        $draft = $this->draft();
        $draft->entity->contacts()->detach();

        $this->actingAs($this->admin())->post(route('outreach.messages.send', $draft))->assertRedirect();

        $this->assertSame([], $this->sentMessages());
        $this->assertSame(OutreachMessage::STATUS_DRAFT, $draft->fresh()->status);
    }

    #[Test]
    public function a_send_cancelled_by_a_mail_listener_keeps_the_draft(): void
    {
        $draft = $this->draft();
        // what the mailer returns when a MessageSending listener (BlockSuppressedRecipients) cancels
        Mail::shouldReceive('to->send')->andReturnNull();

        $this->actingAs($this->admin())->post(route('outreach.messages.send', $draft))->assertRedirect();

        $this->assertSame(OutreachMessage::STATUS_DRAFT, $draft->fresh()->status);
        $this->assertNull($draft->fresh()->sent_via);
    }

    #[Test]
    public function a_mail_service_failure_keeps_the_draft(): void
    {
        $draft = $this->draft();
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('connection refused'));

        $this->actingAs($this->admin())->post(route('outreach.messages.send', $draft))->assertRedirect();

        $this->assertSame(OutreachMessage::STATUS_DRAFT, $draft->fresh()->status);
    }

    #[Test]
    public function i_sent_it_records_a_manual_send(): void
    {
        $draft = $this->draft();

        $this->actingAs($this->admin())->post(route('outreach.messages.sent', $draft))->assertRedirect();

        $this->assertSame(OutreachMessage::SENT_VIA_MANUAL, $draft->fresh()->sent_via);
        $this->assertSame([], $this->sentMessages());
    }

    #[Test]
    public function non_admin_gets_403(): void
    {
        $draft = $this->draft();
        $user = User::factory()->create(['user_status_id' => UserStatus::ACTIVE]);

        $this->actingAs($user)->post(route('outreach.messages.send', $draft))->assertForbidden();
        $this->assertSame([], $this->sentMessages());
    }
}
