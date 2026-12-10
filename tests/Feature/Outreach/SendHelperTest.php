<?php

namespace Tests\Feature\Outreach;

use App\Models\Contact;
use App\Models\Entity;
use App\Models\EntityOutreach;
use App\Models\EntityStatus;
use App\Models\OutreachMessage;
use App\Models\OutreachTemplate;
use App\Models\User;
use App\Models\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SendHelperTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function setUp(): void
    {
        parent::setUp();
        $this->withExceptionHandling();
    }

    private function admin(): User
    {
        $user = User::factory()->create(['name' => 'Geoff Admin', 'user_status_id' => UserStatus::ACTIVE]);
        $user->assignGroup('admin');

        return $user;
    }

    private function page(array $attrs = []): Entity
    {
        $entity = Entity::factory()->create(array_merge([
            'name' => 'Spirit Hall',
            'entity_status_id' => EntityStatus::ACTIVE,
            'instagram_username' => '@spiritpgh',
        ], $attrs));
        $entity->syncOwners([]);
        $entity->contacts()->attach(Contact::create(['name' => 'Booking', 'email' => 'booking@spirit.test']));

        return $entity;
    }

    private function emailTemplate(): OutreachTemplate
    {
        return OutreachTemplate::query()->forChannel('email')->where('is_follow_up', false)->orderBy('sort')->firstOrFail();
    }

    private function prepare(Entity $entity, array $overrides = []): array
    {
        return array_merge([
            'channel' => 'email',
            'address' => 'booking@spirit.test',
            'outreach_template_id' => $this->emailTemplate()->id,
            'subject' => 'Your page on Arcane City',
            'body' => "Hi Spirit Hall,\nclaim it here: {{claim_link}}\nThanks",
        ], $overrides);
    }

    /** @return list<int> */
    private function todoIds(): array
    {
        return app(\App\Services\Outreach\OutreachQueue::class)->todo()->pluck('entities.id')->all();
    }

    #[Test]
    public function page_shows_channels_and_history(): void
    {
        $entity = $this->page();
        OutreachMessage::factory()->create([
            'entity_id' => $entity->id,
            'channel' => 'instagram',
            'address' => 'spiritpgh',
            'status' => OutreachMessage::STATUS_SENT,
            'sent_at' => Carbon::parse('2026-11-02 12:00'),
            'outreach_template_id' => OutreachTemplate::query()->forChannel('instagram')->value('id'),
        ]);

        $this->actingAs($this->admin())
            ->get(route('outreach.entities.show', ['entity' => $entity->slug]))
            ->assertOk()
            ->assertSee('Spirit Hall')
            ->assertSee('booking@spirit.test')
            ->assertSee('@spiritpgh')
            ->assertSee('2 Nov 2026')
            ->assertSee('First contact — Instagram')
            // the email template filled in for this page, claim link left for Prepare
            ->assertSee('Your page on Arcane City')
            ->assertSee(route('entities.show', $entity))
            ->assertSee('Prepare');
    }

    #[Test]
    public function prepare_stores_a_draft_with_a_claim_token_and_keeps_the_entity_on_the_todo_list(): void
    {
        Route::get('claim/{token}', fn () => 'ok')->name('outreach.claim.show');
        Route::getRoutes()->refreshNameLookups();
        $entity = $this->page();
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get(route('outreach.entities.show', ['entity' => $entity->slug]))
            ->assertSee('Include a personal claim link');

        $this->actingAs($admin)
            ->post(route('outreach.messages.store', ['entity' => $entity->slug]), $this->prepare($entity, ['include_claim_link' => '1']))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('outreach.entities.show', ['entity' => $entity->slug]));

        $message = OutreachMessage::query()->where('entity_id', $entity->id)->sole();
        $this->assertSame(OutreachMessage::STATUS_DRAFT, $message->status);
        $this->assertSame('booking@spirit.test', $message->address);
        $this->assertSame($entity->contacts()->value('contacts.id'), $message->contact_id);
        $this->assertSame($admin->id, $message->created_by);
        $this->assertSame(40, strlen((string) $message->claim_token));
        $this->assertTrue($message->claim_expires_at->between(now()->addDays(89), now()->addDays(91)));
        $this->assertStringContainsString(url('claim/'.$message->claim_token), $message->body);
        $this->assertStringNotContainsString('{{claim_link}}', $message->body);
        $this->assertNull($message->sent_at);

        $this->assertContains($entity->id, $this->todoIds());

        $this->actingAs($admin)
            ->get(route('outreach.entities.show', ['entity' => $entity->slug]))
            ->assertSee('Ready to send')
            ->assertSee('mailto:booking@spirit.test?subject=', false)
            ->assertSee('I sent it');
    }

    #[Test]
    public function without_the_claim_route_the_link_is_left_out(): void
    {
        $entity = $this->page();
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get(route('outreach.entities.show', ['entity' => $entity->slug]))
            ->assertDontSee('Include a personal claim link');

        $this->actingAs($admin)
            ->post(route('outreach.messages.store', ['entity' => $entity->slug]), $this->prepare($entity, ['include_claim_link' => '1']))
            ->assertSessionHasNoErrors();

        $message = OutreachMessage::query()->where('entity_id', $entity->id)->sole();
        $this->assertNull($message->claim_token);
        $this->assertSame("Hi Spirit Hall,\nclaim it here: \nThanks", str_replace("\r\n", "\n", $message->body));
    }

    #[Test]
    public function i_sent_it_marks_sent_and_takes_it_off_the_todo_list(): void
    {
        $entity = $this->page();
        $draft = OutreachMessage::factory()->create([
            'entity_id' => $entity->id,
            'address' => 'booking@spirit.test',
            'status' => OutreachMessage::STATUS_DRAFT,
            'sent_at' => null,
        ]);
        $this->assertContains($entity->id, $this->todoIds());

        $this->actingAs($this->admin())
            ->post(route('outreach.messages.sent', $draft))
            ->assertRedirect(route('outreach.entities.show', ['entity' => $entity->slug]));

        $draft->refresh();
        $this->assertSame(OutreachMessage::STATUS_SENT, $draft->status);
        $this->assertNotNull($draft->sent_at);
        $this->assertNotNull($draft->status_changed_at);
        $this->assertNotContains($entity->id, $this->todoIds());

        // a second click changes nothing
        $sentAt = $draft->sent_at;
        $this->travel(1)->hours();
        $this->actingAs($this->admin())->post(route('outreach.messages.sent', $draft))->assertRedirect();
        $this->assertTrue($draft->fresh()->sent_at->equalTo($sentAt));
    }

    #[Test]
    public function second_message_needs_the_again_box(): void
    {
        $entity = $this->page();
        OutreachMessage::factory()->create([
            'entity_id' => $entity->id,
            'status' => OutreachMessage::STATUS_SENT,
            'sent_at' => Carbon::parse('2026-11-02 12:00'),
        ]);
        $admin = $this->admin();
        $url = route('outreach.entities.show', ['entity' => $entity->slug]);

        $this->actingAs($admin)
            ->from($url)
            ->post(route('outreach.messages.store', ['entity' => $entity->slug]), $this->prepare($entity))
            ->assertRedirect($url)
            ->assertSessionHasErrors(['again' => 'You already wrote to Spirit Hall on 2 Nov 2026. Tick the box to write again.']);
        $this->assertSame(0, OutreachMessage::query()->where('status', OutreachMessage::STATUS_DRAFT)->count());

        $this->actingAs($admin)
            ->post(route('outreach.messages.store', ['entity' => $entity->slug]), $this->prepare($entity, ['again' => '1']))
            ->assertSessionHasNoErrors();
        $this->assertSame(1, OutreachMessage::query()->where('status', OutreachMessage::STATUS_DRAFT)->count());
    }

    #[Test]
    public function do_not_contact_blocks_prepare(): void
    {
        $entity = $this->page();
        EntityOutreach::for($entity)->update(['do_not_contact_at' => now(), 'do_not_contact_note' => 'Asked us not to']);
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get(route('outreach.entities.show', ['entity' => $entity->slug]))
            ->assertOk()
            ->assertSee('Do not contact')
            ->assertSee('Asked us not to')
            ->assertDontSee('Prepare');

        $this->actingAs($admin)
            ->post(route('outreach.messages.store', ['entity' => $entity->slug]), $this->prepare($entity, ['again' => '1']))
            ->assertSessionHasErrors('do_not_contact');
        $this->assertSame(0, OutreachMessage::query()->count());
    }

    #[Test]
    public function address_must_belong_to_the_entity(): void
    {
        $entity = $this->page();
        $other = $this->page(['name' => 'Elsewhere', 'instagram_username' => 'elsewhere']);
        $admin = $this->admin();

        foreach ([
            ['address' => 'someone@else.test'],
            ['channel' => 'instagram', 'address' => 'elsewhere', 'subject' => null],
            ['channel' => 'instagram', 'address' => 'booking@spirit.test'],
        ] as $overrides) {
            $this->actingAs($admin)
                ->post(route('outreach.messages.store', ['entity' => $entity->slug]), $this->prepare($entity, $overrides))
                ->assertSessionHasErrors('address');
        }

        $followUp = OutreachMessage::factory()->create(['entity_id' => $other->id]);
        $this->actingAs($admin)
            ->post(route('outreach.messages.store', ['entity' => $entity->slug]), $this->prepare($entity, ['follow_up_of_id' => $followUp->id, 'again' => '1']))
            ->assertSessionHasErrors('follow_up_of_id');

        $this->assertSame(1, OutreachMessage::query()->count());
    }

    #[Test]
    public function long_message_offers_copy_instead_of_a_full_mailto(): void
    {
        $entity = $this->page();
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post(route('outreach.messages.store', ['entity' => $entity->slug]), $this->prepare($entity, ['body' => str_repeat('A long line of text. ', 120)]))
            ->assertSessionHasNoErrors();

        $html = $this->actingAs($admin)
            ->get(route('outreach.entities.show', ['entity' => $entity->slug]))
            ->assertOk()
            ->assertSee('too long for a mail link')
            ->assertSee('data-outreach-copy', false)
            ->getContent();

        preg_match_all('/href="(mailto:[^"]*)"/', $html, $links);
        $this->assertNotEmpty($links[1]);
        foreach ($links[1] as $href) {
            $this->assertStringContainsString('subject=', $href);
            $this->assertStringNotContainsString('body=', $href);
        }
    }

    #[Test]
    public function instagram_draft_offers_copy_and_open(): void
    {
        $entity = $this->page();
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post(route('outreach.messages.store', ['entity' => $entity->slug]), [
                'channel' => 'instagram',
                'address' => 'spiritpgh',
                'body' => 'Hi <b>Spirit Hall</b>',
            ])
            ->assertSessionHasNoErrors();

        $message = OutreachMessage::query()->where('entity_id', $entity->id)->sole();
        $this->assertNull($message->contact_id);
        $this->assertNull($message->subject);

        $this->actingAs($admin)
            ->get(route('outreach.entities.show', ['entity' => $entity->slug]))
            ->assertSee('Copy and open Instagram')
            ->assertSee('data-outreach-open="https://ig.me/m/spiritpgh"', false)
            ->assertSee('data-outreach-copy="Hi &lt;b&gt;Spirit Hall&lt;/b&gt;"', false)
            ->assertDontSee('<b>Spirit Hall</b>', false);
    }

    #[Test]
    public function only_drafts_can_be_discarded(): void
    {
        $entity = $this->page();
        $admin = $this->admin();
        $draft = OutreachMessage::factory()->create(['entity_id' => $entity->id, 'status' => OutreachMessage::STATUS_DRAFT, 'sent_at' => null]);
        $sent = OutreachMessage::factory()->create(['entity_id' => $entity->id]);

        $this->actingAs($admin)
            ->delete(route('outreach.messages.destroy', $sent))
            ->assertStatus(422);
        $this->assertModelExists($sent);

        $this->actingAs($admin)
            ->delete(route('outreach.messages.destroy', $draft))
            ->assertRedirect(route('outreach.entities.show', ['entity' => $entity->slug]));
        $this->assertModelMissing($draft);
    }

    #[Test]
    public function draft_and_unlisted_pages_are_not_found(): void
    {
        $admin = $this->admin();

        foreach ([EntityStatus::DRAFT, EntityStatus::UNLISTED] as $status) {
            $entity = $this->page(['name' => 'Hidden '.$status, 'entity_status_id' => $status]);
            $this->actingAs($admin)
                ->get(route('outreach.entities.show', ['entity' => $entity->slug]))
                ->assertNotFound();
            $this->actingAs($admin)
                ->post(route('outreach.messages.store', ['entity' => $entity->slug]), $this->prepare($entity))
                ->assertNotFound();
        }
    }

    #[Test]
    public function non_admin_gets_403(): void
    {
        $entity = $this->page();
        $message = OutreachMessage::factory()->create(['entity_id' => $entity->id, 'status' => OutreachMessage::STATUS_DRAFT]);
        $user = User::factory()->create(['user_status_id' => UserStatus::ACTIVE]);

        $this->get(route('outreach.entities.show', ['entity' => $entity->slug]))->assertRedirect(route('login'));

        $this->actingAs($user)->get(route('outreach.entities.show', ['entity' => $entity->slug]))->assertForbidden();
        $this->actingAs($user)->post(route('outreach.messages.store', ['entity' => $entity->slug]), $this->prepare($entity))->assertForbidden();
        $this->actingAs($user)->post(route('outreach.messages.sent', $message))->assertForbidden();
        $this->actingAs($user)->delete(route('outreach.messages.destroy', $message))->assertForbidden();
        $this->assertSame(OutreachMessage::STATUS_DRAFT, $message->fresh()->status);
    }
}
