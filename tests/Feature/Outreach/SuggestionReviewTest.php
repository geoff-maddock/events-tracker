<?php

namespace Tests\Feature\Outreach;

use App\Jobs\DiscoverEntityContacts;
use App\Models\Activity;
use App\Models\Contact;
use App\Models\Entity;
use App\Models\EntityStatus;
use App\Models\OutreachSuggestion;
use App\Models\User;
use App\Models\UserStatus;
use App\Models\Visibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SuggestionReviewTest extends TestCase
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
        $user = User::factory()->create(['user_status_id' => UserStatus::ACTIVE]);
        $user->assignGroup('admin');

        return $user;
    }

    private function page(string $name, int $status = EntityStatus::ACTIVE): Entity
    {
        return Entity::factory()->create(['name' => $name, 'entity_status_id' => $status]);
    }

    private function suggestion(Entity $entity, string $email, array $attrs = []): OutreachSuggestion
    {
        return OutreachSuggestion::factory()->create(array_merge([
            'entity_id' => $entity->id,
            'email' => $email,
        ], $attrs));
    }

    #[Test]
    public function accept_creates_a_public_held_email_contact_and_logs_it(): void
    {
        $admin = $this->admin();
        $entity = $this->page('Basement Tapes');
        $suggestion = $this->suggestion($entity, 'booking@basement.test');

        $this->actingAs($admin)->post(route('outreach.suggestions.accept', $suggestion))
            ->assertRedirect()
            ->assertSessionHas('flash_message.level', 'success');

        $suggestion->refresh();
        $this->assertSame(OutreachSuggestion::STATUS_ACCEPTED, $suggestion->status);
        $this->assertSame($admin->id, $suggestion->reviewed_by);
        $this->assertNotNull($suggestion->reviewed_at);

        $contact = Contact::findOrFail($suggestion->contact_id);
        $this->assertSame('Basement Tapes', $contact->name);
        $this->assertSame('booking@basement.test', $contact->email);
        $this->assertSame('Email', $contact->type);
        $this->assertSame(Visibility::where('name', 'Public')->value('id'), $contact->visibility_id);
        $this->assertTrue($contact->auto_mail_hold);
        $this->assertTrue($entity->contacts()->whereKey($contact->id)->exists());

        $this->assertTrue(Activity::query()
            ->where('object_table', 'Entity')
            ->where('object_id', $entity->id)
            ->where('message', 'Accepted outreach contact booking@basement.test')
            ->exists());
    }

    #[Test]
    public function accept_twice_creates_one_contact_and_one_pivot_row(): void
    {
        $admin = $this->admin();
        $entity = $this->page('Double Click');
        $suggestion = $this->suggestion($entity, 'hi@double.test');
        $before = Contact::count();

        $this->actingAs($admin)->post(route('outreach.suggestions.accept', $suggestion))->assertRedirect();
        $this->actingAs($admin)->post(route('outreach.suggestions.accept', $suggestion))
            ->assertRedirect()
            ->assertSessionHas('flash_message.message');

        $this->assertSame($before + 1, Contact::count());
        $this->assertSame(1, DB::table('contact_entity')->where('entity_id', $entity->id)->count());
    }

    #[Test]
    public function accept_after_the_contact_was_deleted_does_not_recreate_it(): void
    {
        $admin = $this->admin();
        $entity = $this->page('Gone Again');
        $suggestion = $this->suggestion($entity, 'gone@again.test');

        $this->actingAs($admin)->post(route('outreach.suggestions.accept', $suggestion))->assertRedirect();
        Contact::findOrFail($suggestion->refresh()->contact_id)->delete();
        $before = Contact::count();

        $this->actingAs($admin)->post(route('outreach.suggestions.accept', $suggestion))
            ->assertRedirect()
            ->assertSessionHas('flash_message.level', 'info');

        $this->assertSame($before, Contact::count());
        $this->assertSame(0, $entity->contacts()->count());
        $this->assertSame(OutreachSuggestion::STATUS_ACCEPTED, $suggestion->refresh()->status);
        $this->assertNull($suggestion->contact_id);
    }

    #[Test]
    public function accept_on_a_rejected_suggestion_changes_nothing(): void
    {
        $admin = $this->admin();
        $suggestion = $this->suggestion($this->page('Said No'), 'no@said.test', ['status' => OutreachSuggestion::STATUS_REJECTED]);
        $before = Contact::count();

        $this->actingAs($admin)->post(route('outreach.suggestions.accept', $suggestion))
            ->assertRedirect()
            ->assertSessionHas('flash_message.level', 'info');

        $this->assertSame($before, Contact::count());
        $this->assertSame(OutreachSuggestion::STATUS_REJECTED, $suggestion->refresh()->status);
    }

    /** @return array<string, array{int}> */
    public static function hiddenStatuses(): array
    {
        return ['draft' => [EntityStatus::DRAFT], 'unlisted' => [EntityStatus::UNLISTED]];
    }

    #[Test]
    #[DataProvider('hiddenStatuses')]
    public function accept_and_reject_404_for_a_draft_or_unlisted_page(int $status): void
    {
        $admin = $this->admin();
        $entity = $this->page('Not Shown', $status);
        $suggestion = $this->suggestion($entity, 'hidden@notshown.test');
        $before = Contact::count();

        $this->actingAs($admin)->post(route('outreach.suggestions.accept', $suggestion))->assertNotFound();
        $this->actingAs($admin)->post(route('outreach.suggestions.reject', $suggestion))->assertNotFound();
        $this->actingAs($admin)->post(route('outreach.suggestions.reject', $suggestion), ['everywhere' => '1'])->assertNotFound();

        $suggestion->refresh();
        $this->assertSame(OutreachSuggestion::STATUS_PENDING, $suggestion->status);
        $this->assertFalse($suggestion->rejected_everywhere);
        $this->assertNull($suggestion->reviewed_by);
        $this->assertSame($before, Contact::count());
        $this->assertSame(0, Entity::withUnlisted()->findOrFail($entity->id)->contacts()->count());
    }

    #[Test]
    public function reject_shown_changes_only_reviewable_pending_rows(): void
    {
        $admin = $this->admin();
        $pending = $this->suggestion($this->page('Still Waiting'), 'wait@still.test');
        $accepted = $this->suggestion($this->page('Taken Already'), 'taken@already.test');
        $this->actingAs($admin)->post(route('outreach.suggestions.accept', $accepted))->assertRedirect();
        $contactId = $accepted->refresh()->contact_id;
        $draft = $this->suggestion($this->page('Drafty', EntityStatus::DRAFT), 'draft@drafty.test');

        $this->actingAs($admin)->post(route('outreach.suggestions.reject-shown'), ['ids' => [$pending->id, $accepted->id, $draft->id]])
            ->assertRedirect()
            ->assertSessionHas('flash_message.message', 'Rejected 1 address.');

        $this->assertSame(OutreachSuggestion::STATUS_REJECTED, $pending->refresh()->status);
        $this->assertSame(OutreachSuggestion::STATUS_ACCEPTED, $accepted->refresh()->status);
        $this->assertSame($contactId, $accepted->contact_id);
        $this->assertNotNull(Contact::find($contactId));
        $this->assertSame(OutreachSuggestion::STATUS_PENDING, $draft->refresh()->status);
        $this->assertNull($draft->reviewed_by);
    }

    #[Test]
    public function reject_keeps_the_row_and_hides_it_from_the_queue(): void
    {
        $admin = $this->admin();
        $entity = $this->page('Nope Collective');
        $suggestion = $this->suggestion($entity, 'nope@collective.test');

        $this->actingAs($admin)->get(route('outreach.review'))->assertOk()->assertSee('nope@collective.test');

        $this->actingAs($admin)->post(route('outreach.suggestions.reject', $suggestion))
            ->assertRedirect()
            ->assertSessionHas('flash_message.level', 'success');

        $suggestion->refresh();
        $this->assertSame(OutreachSuggestion::STATUS_REJECTED, $suggestion->status);
        $this->assertFalse($suggestion->rejected_everywhere);
        $this->assertSame($admin->id, $suggestion->reviewed_by);
        $this->assertSame(0, $entity->contacts()->count());

        // (the toast from the reject still names the address once)
        $this->actingAs($admin)->get(route('outreach.review'))
            ->assertOk()
            ->assertSee('Nothing waiting for review.')
            ->assertViewHas('suggestions', fn ($page) => $page->isEmpty());
    }

    #[Test]
    public function reject_everywhere_sets_the_flag(): void
    {
        $admin = $this->admin();
        $suggestion = $this->suggestion($this->page('Everywhere Band'), 'info@everywhere.test');
        $other = $this->suggestion($this->page('Elsewhere Band'), 'info@everywhere.test');

        $this->actingAs($admin)->post(route('outreach.suggestions.reject', $suggestion), ['everywhere' => '1'])
            ->assertRedirect();

        $this->assertTrue($suggestion->refresh()->rejected_everywhere);
        $this->assertTrue(OutreachSuggestion::isRejectedEverywhere('info@everywhere.test'));
        // the same address waiting on another page leaves the queue too
        $this->assertSame(OutreachSuggestion::STATUS_REJECTED, $other->refresh()->status);
    }

    #[Test]
    public function reject_all_shown_rejects_the_posted_pending_rows(): void
    {
        $admin = $this->admin();
        $a = $this->suggestion($this->page('Alpha'), 'a@alpha.test');
        $b = $this->suggestion($this->page('Bravo'), 'b@bravo.test');
        $c = $this->suggestion($this->page('Charlie'), 'c@charlie.test');

        $this->actingAs($admin)->post(route('outreach.suggestions.reject-shown'), ['ids' => [$a->id, $b->id]])
            ->assertRedirect()
            ->assertSessionHas('flash_message.level', 'success');

        $this->assertSame(OutreachSuggestion::STATUS_REJECTED, $a->refresh()->status);
        $this->assertSame(OutreachSuggestion::STATUS_REJECTED, $b->refresh()->status);
        $this->assertSame(OutreachSuggestion::STATUS_PENDING, $c->refresh()->status);
    }

    #[Test]
    public function an_address_on_three_pages_is_flagged_shared(): void
    {
        $admin = $this->admin();
        $this->suggestion($this->page('Shared One'), 'office@shared.test');
        $this->suggestion($this->page('Shared Two'), 'office@shared.test');
        $third = $this->page('Shared Three');
        $third->contacts()->attach(Contact::create(['name' => 'Shared Three', 'email' => 'office@shared.test']));
        $this->suggestion($this->page('Loner'), 'solo@loner.test');

        $response = $this->actingAs($admin)->get(route('outreach.review'))->assertOk();
        $response->assertSee('Shared address');
        $response->assertSee('Shared Three');
        $this->assertSame(2, substr_count($response->getContent(), 'Shared address'));
    }

    #[Test]
    public function queue_shows_candidates_only_and_escapes_page_text(): void
    {
        $admin = $this->admin();
        $this->suggestion($this->page('Visible Venue'), 'v@visible.test', [
            'snippet' => '<script>alert(1)</script> write to us',
            'source_url' => 'javascript:alert(1)',
        ]);
        $this->suggestion($this->page('Draft Venue', EntityStatus::DRAFT), 'd@draft.test');
        $this->suggestion($this->page('Hidden Venue', EntityStatus::UNLISTED), 'h@hidden.test');

        $this->actingAs($admin)->get(route('outreach.review'))
            ->assertOk()
            ->assertSee('Visible Venue')
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt; write to us', false)
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertDontSee('href="javascript:alert(1)"', false)
            ->assertDontSee('d@draft.test')
            ->assertDontSee('h@hidden.test')
            ->assertSee('noindex');
    }

    #[Test]
    public function review_page_query_count_does_not_grow_with_rows(): void
    {
        $admin = $this->admin();
        $count = function () use ($admin): int {
            $n = 0;
            DB::listen(function () use (&$n) {
                $n++;
            });
            $this->actingAs($admin)->get(route('outreach.review'))->assertOk();

            return $n;
        };

        for ($i = 0; $i < 2; $i++) {
            $this->suggestion($this->page('Few '.$i), 'few'.$i.'@rows.test');
        }
        $count();
        $few = $count();

        for ($i = 0; $i < 4; $i++) {
            $this->suggestion($this->page('Many '.$i), 'many'.$i.'@rows.test');
        }
        $many = $count();

        $this->assertSame($few, $many);
    }

    #[Test]
    public function find_contacts_queues_discovery(): void
    {
        Queue::fake();
        $admin = $this->admin();
        $entity = $this->page('Seek Club');

        $this->actingAs($admin)->from(route('outreach.todo'))
            ->post(route('outreach.entities.discover', ['entity' => $entity->slug]))
            ->assertRedirect(route('outreach.todo'))
            ->assertSessionHas('flash_message.message', 'Looking for contacts for Seek Club. Results appear in Review.');

        Queue::assertPushed(DiscoverEntityContacts::class, fn ($job) => $job->entityId === $entity->id && $job->userId === $admin->id);
    }

    #[Test]
    public function non_admin_cannot_accept_or_reject(): void
    {
        Queue::fake();
        $user = User::factory()->create(['user_status_id' => UserStatus::ACTIVE]);
        $entity = $this->page('Locked Out');
        $suggestion = $this->suggestion($entity, 'x@locked.test');

        $this->actingAs($user)->get(route('outreach.review'))->assertForbidden();
        $this->actingAs($user)->post(route('outreach.suggestions.accept', $suggestion))->assertForbidden();
        $this->actingAs($user)->post(route('outreach.suggestions.reject', $suggestion))->assertForbidden();
        $this->actingAs($user)->post(route('outreach.suggestions.reject-shown'), ['ids' => [$suggestion->id]])->assertForbidden();
        $this->actingAs($user)->post(route('outreach.entities.discover', ['entity' => $entity->slug]))->assertForbidden();

        $this->assertSame(OutreachSuggestion::STATUS_PENDING, $suggestion->refresh()->status);
        Queue::assertNothingPushed();
    }

    #[Test]
    public function there_is_no_bulk_accept_route(): void
    {
        $this->assertFalse(Route::has('outreach.suggestions.accept-shown'));
    }
}
