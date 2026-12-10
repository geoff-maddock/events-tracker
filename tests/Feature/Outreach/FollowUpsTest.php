<?php

namespace Tests\Feature\Outreach;

use App\Models\Contact;
use App\Models\Entity;
use App\Models\EntityOutreach;
use App\Models\EntityStatus;
use App\Models\OutreachMessage;
use App\Models\OutreachSuggestion;
use App\Models\OutreachTemplate;
use App\Models\User;
use App\Models\UserStatus;
use App\Services\Outreach\OutreachQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class FollowUpsTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function setUp(): void
    {
        parent::setUp();
        $this->withExceptionHandling();
        Carbon::setTestNow('2026-12-10 12:00:00');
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

    private function page(string $name, int $status = EntityStatus::ACTIVE): Entity
    {
        $entity = Entity::factory()->create([
            'name' => $name,
            'entity_status_id' => $status,
            'instagram_username' => strtolower(str_replace(' ', '', $name)),
        ]);
        $entity->syncOwners([]);
        $entity->contacts()->attach(Contact::create(['name' => $name, 'email' => strtolower(str_replace(' ', '', $name)).'@example.test']));

        return $entity;
    }

    private function sent(Entity $entity, int $daysAgo, array $attrs = []): OutreachMessage
    {
        return OutreachMessage::factory()->create(array_merge([
            'entity_id' => $entity->id,
            'channel' => 'email',
            'address' => strtolower(str_replace(' ', '', $entity->name)).'@example.test',
            'status' => OutreachMessage::STATUS_SENT,
            'sent_at' => now()->subDays($daysAgo),
        ], $attrs));
    }

    /** @return list<int> */
    private function followUpIds(): array
    {
        return app(OutreachQueue::class)->followUps()->pluck('outreach_messages.id')->all();
    }

    #[Test]
    public function a_message_sent_15_days_ago_is_listed_and_one_sent_13_days_ago_is_not(): void
    {
        $old = $this->sent($this->page('Old Hall'), 15);
        $older = $this->sent($this->page('Older Hall'), 30);
        $recent = $this->sent($this->page('Recent Hall'), 13);

        // oldest first
        $this->assertSame([$older->id, $old->id], $this->followUpIds());
        $this->assertNotContains($recent->id, $this->followUpIds());

        $this->actingAs($this->admin())
            ->get(route('outreach.follow-ups'))
            ->assertOk()
            ->assertSeeInOrder(['Older Hall', 'Old Hall'])
            ->assertSee('oldhall@example.test')
            ->assertSee('25 Nov 2026')
            ->assertSee('15 days')
            ->assertDontSee('Recent Hall');
    }

    #[Test]
    public function a_page_claimed_since_is_not_listed(): void
    {
        $owned = $this->page('Owned Hall');
        $owner = User::factory()->create(['user_status_id' => UserStatus::ACTIVE]);
        $owned->syncOwners([$owner->id]);
        $ownedMessage = $this->sent($owned, 15);

        // an admin owner leaves the page unclaimed, as on the to-do list
        $adminOwned = $this->page('Admin Hall');
        $adminOwned->syncOwners([$this->admin()->id]);
        $adminMessage = $this->sent($adminOwned, 15);

        $this->assertSame([$adminMessage->id], $this->followUpIds());
        $this->assertNotContains($ownedMessage->id, $this->followUpIds());

        $this->actingAs($this->admin())
            ->get(route('outreach.follow-ups'))
            ->assertOk()
            ->assertSee('Admin Hall')
            ->assertDontSee('Owned Hall');
    }

    #[Test]
    public function a_later_message_to_the_same_entity_removes_the_earlier_one(): void
    {
        $entity = $this->page('Two Notes');
        $first = $this->sent($entity, 40);
        $second = $this->sent($entity, 20, ['channel' => 'instagram', 'address' => 'twonotes']);

        $this->assertSame([$second->id], $this->followUpIds());

        // a later reply of any kind removes it too
        $this->sent($entity, 2, ['status' => OutreachMessage::STATUS_REPLIED]);
        $this->assertSame([], $this->followUpIds());

        // a draft is not a message sent
        $other = $this->page('Draft After');
        $sent = $this->sent($other, 20);
        $this->sent($other, 0, ['status' => OutreachMessage::STATUS_DRAFT, 'sent_at' => null]);
        $this->assertSame([$sent->id], $this->followUpIds());
        $this->assertNotContains($first->id, $this->followUpIds());
    }

    #[Test]
    public function replied_no_response_and_declined_are_not_listed(): void
    {
        $this->sent($this->page('Replied Hall'), 20, ['status' => OutreachMessage::STATUS_REPLIED]);
        $this->sent($this->page('Quiet Hall'), 20, ['status' => OutreachMessage::STATUS_NO_RESPONSE]);
        $this->sent($this->page('Declined Hall'), 20, ['status' => OutreachMessage::STATUS_DECLINED]);
        $this->sent($this->page('Claimed Hall'), 20, ['status' => OutreachMessage::STATUS_CLAIMED]);

        // a page that asked not to be contacted, though its message still says sent
        $held = $this->page('Hold Hall');
        $this->sent($held, 20);
        EntityOutreach::for($held)->update(['do_not_contact_at' => now()]);

        // Draft and Unlisted pages never appear
        $this->sent($this->page('Draft Hall', EntityStatus::DRAFT), 20);
        $this->sent($this->page('Unlisted Hall', EntityStatus::UNLISTED), 20);

        $this->assertSame([], $this->followUpIds());

        $this->actingAs($this->admin())
            ->get(route('outreach.follow-ups'))
            ->assertOk()
            ->assertSee('No follow-ups due')
            ->assertDontSee('Unlisted Hall');
    }

    #[Test]
    public function follow_up_button_opens_the_helper_with_a_follow_up_template_and_sets_follow_up_of_id(): void
    {
        $entity = $this->page('Spirit Hall');
        $earlier = $this->sent($entity, 20, ['channel' => 'instagram', 'address' => 'spirithall']);
        $admin = $this->admin();
        $helper = route('outreach.entities.show', ['entity' => $entity->slug, 'follow_up_of' => $earlier->id]);

        $this->actingAs($admin)
            ->get(route('outreach.follow-ups'))
            ->assertOk()
            ->assertSee('Write follow-up')
            ->assertSee($helper, false);

        $template = OutreachTemplate::query()->forChannel('instagram')->where('is_follow_up', true)->orderBy('sort')->firstOrFail();
        $this->actingAs($admin)
            ->get($helper)
            ->assertOk()
            ->assertSee('<option value="'.$template->id.'" selected', false)
            ->assertSee('name="follow_up_of_id" value="'.$earlier->id.'"', false);

        $this->actingAs($admin)
            ->post(route('outreach.messages.store', ['entity' => $entity->slug]), [
                'channel' => 'instagram',
                'address' => 'spirithall',
                'outreach_template_id' => $template->id,
                'body' => 'Hi again',
                'again' => '1',
                'follow_up_of_id' => $earlier->id,
            ])
            ->assertSessionHasNoErrors();

        $draft = OutreachMessage::query()->where('entity_id', $entity->id)->where('status', OutreachMessage::STATUS_DRAFT)->sole();
        $this->assertSame($earlier->id, $draft->follow_up_of_id);
        $this->assertSame($template->id, $draft->outreach_template_id);
    }

    #[Test]
    public function the_tabs_count_follow_ups_and_reviewable_suggestions(): void
    {
        $this->sent($this->page('Old Hall'), 20);
        $this->sent($this->page('Older Hall'), 30);
        $this->sent($this->page('Hidden Hall', EntityStatus::UNLISTED), 30);
        $page = $this->page('Found Hall');
        OutreachSuggestion::factory()->create(['entity_id' => $page->id, 'email' => 'found@hall.test']);
        $hidden = $this->page('Draft Found', EntityStatus::DRAFT);
        OutreachSuggestion::factory()->create(['entity_id' => $hidden->id, 'email' => 'draft@hall.test']);

        $html = $this->actingAs($this->admin())->get(route('outreach.todo'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#Review\s*<span[^>]*>1</span>#', $html);
        $this->assertMatchesRegularExpression('#Follow-ups\s*<span[^>]*>2</span>#', $html);
    }
}
