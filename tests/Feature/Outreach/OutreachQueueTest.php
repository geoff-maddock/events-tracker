<?php

namespace Tests\Feature\Outreach;

use App\Models\Contact;
use App\Models\Entity;
use App\Models\EntityOutreach;
use App\Models\EntityStatus;
use App\Models\Follow;
use App\Models\Link;
use App\Models\OutreachMessage;
use App\Models\Role;
use App\Models\Tag;
use App\Models\User;
use App\Models\UserStatus;
use App\Services\Outreach\OutreachQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class OutreachQueueTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private OutreachQueue $queue;

    public function setUp(): void
    {
        parent::setUp();
        $this->withExceptionHandling();
        $this->queue = new OutreachQueue();
    }

    /** An unclaimed, emailable page. */
    private function page(string $name, int $status = EntityStatus::ACTIVE, array $attrs = [], bool $email = true): Entity
    {
        $entity = Entity::factory()->create(array_merge([
            'name' => $name,
            'entity_status_id' => $status,
            'instagram_username' => null,
        ], $attrs));
        $entity->syncOwners([]);

        if ($email) {
            $entity->contacts()->attach(Contact::create(['name' => $name, 'email' => strtolower($name).'@example.test']));
        }

        return $entity;
    }

    private function follow(Entity $entity, int $times): void
    {
        for ($i = 0; $i < $times; $i++) {
            Follow::factory()->of($entity)->create();
        }
    }

    private function user(?string $group = null): User
    {
        $user = User::factory()->create(['user_status_id' => UserStatus::ACTIVE]);
        if ($group) {
            $user->assignGroup($group);
        }

        return $user;
    }

    /** @return list<string> */
    private function todoNames(?string $channel = null, ?string $role = null, ?string $tag = null): array
    {
        return $this->queue->todo($channel, $role, $tag)->pluck('name')->all();
    }

    #[Test]
    public function todo_lists_active_before_inactive_then_by_popularity(): void
    {
        $one = $this->page('One');
        $three = $this->page('Three');
        $five = $this->page('Five', EntityStatus::INACTIVE);
        $this->follow($one, 1);
        $this->follow($three, 3);
        $this->follow($five, 5);

        $this->assertSame(['Three', 'One', 'Five'], $this->todoNames());
    }

    #[Test]
    public function todo_leaves_out_claimed_declined_messaged_draft_and_unlisted(): void
    {
        $this->page('Stays');

        $claimed = $this->page('Claimed');
        $claimed->syncOwners([$this->user()->id]);

        $declined = $this->page('Declined');
        EntityOutreach::for($declined)->update(['do_not_contact_at' => now()]);

        $messaged = $this->page('Messaged');
        OutreachMessage::factory()->create(['entity_id' => $messaged->id]);

        $drafted = $this->page('Drafted');
        OutreachMessage::factory()->create(['entity_id' => $drafted->id, 'status' => OutreachMessage::STATUS_DRAFT, 'sent_at' => null]);

        $this->page('Unlisted', EntityStatus::UNLISTED);
        $this->page('Drafty', EntityStatus::DRAFT);

        // even an admin sees neither
        $this->actingAs($this->user('admin'));

        $this->assertSame(['Drafted', 'Stays'], $this->todoNames());
    }

    #[Test]
    public function todo_keeps_an_entity_owned_only_by_an_admin_or_by_nobody(): void
    {
        $this->page('Nobody');

        $byAdmin = $this->page('Admin owned');
        $byAdmin->syncOwners([$this->user('admin')->id, $this->user('super_admin')->id]);

        $mixed = $this->page('Mixed owners');
        $mixed->syncOwners([$this->user('admin')->id, $this->user()->id]);

        $this->assertSame(['Admin owned', 'Nobody'], $this->todoNames());
    }

    #[Test]
    public function todo_channel_filter(): void
    {
        $this->page('Email only');
        $this->page('Insta only', attrs: ['instagram_username' => 'insta'], email: false);
        $this->page('Both', attrs: ['instagram_username' => 'both']);
        $this->page('Neither', email: false);
        // a contact with a blank email is not an email contact
        $blank = $this->page('Blank email', email: false);
        $blank->contacts()->attach(Contact::create(['name' => 'x', 'email' => '']));

        $this->assertSame(['Both', 'Email only', 'Insta only'], $this->todoNames());
        $this->assertSame(['Both', 'Email only'], $this->todoNames('email'));
        $this->assertSame(['Both', 'Insta only'], $this->todoNames('instagram'));
    }

    #[Test]
    public function todo_filters_by_role_and_tag(): void
    {
        $role = Role::create(['name' => 'Venue', 'slug' => 'venue-x', 'short' => 'v']);
        $tag = Tag::create(['name' => 'Noise Night', 'slug' => 'noise-night']);

        $a = $this->page('A');
        $a->roles()->attach($role);
        $a->tags()->attach($tag);
        $this->page('B');

        $this->assertSame(['A'], $this->todoNames(role: 'venue'));
        $this->assertSame(['A'], $this->todoNames(tag: 'noise-night'));
        $this->assertSame(['A'], $this->todoNames(tag: 'Noise Night'));
        $this->assertSame([], $this->todoNames(role: 'artist-nope'));
    }

    #[Test]
    public function coverage_counts_split_instagram_and_nothing(): void
    {
        $this->page('Emailer');
        $this->page('Insta', attrs: ['instagram_username' => 'insta'], email: false);
        $unchecked = $this->page('Unchecked', email: false);
        $unchecked->links()->attach(Link::create(['url' => 'https://a.test', 'text' => 'a']));
        $checked = $this->page('Checked', EntityStatus::INACTIVE, email: false);
        $checked->links()->attach(Link::create(['url' => 'https://b.test', 'text' => 'b']));
        EntityOutreach::for($checked)->update(['discovery_checked_at' => now(), 'discovery_status' => EntityOutreach::DISCOVERY_NONE]);
        $this->page('Bare', email: false);
        // not candidates
        $this->page('Unlisted', EntityStatus::UNLISTED, email: false);
        $this->page('Draft', EntityStatus::DRAFT, email: false);

        $this->assertSame([
            'total' => 5,
            'with_email' => 1,
            'instagram_only' => 1,
            'nothing' => 3,
            'nothing_unchecked_links' => 1,
            'nothing_checked_none' => 1,
            'nothing_no_links' => 1,
        ], $this->queue->coverage());

        $this->assertSame(['Insta'], $this->queue->instagramOnly()->pluck('name')->all());
        $this->assertSame(['Bare', 'Checked', 'Unchecked'], $this->queue->nothing()->pluck('name')->all());
    }
}
