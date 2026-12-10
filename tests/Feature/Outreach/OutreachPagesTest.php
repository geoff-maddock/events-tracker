<?php

namespace Tests\Feature\Outreach;

use App\Models\Contact;
use App\Models\Entity;
use App\Models\EntityOutreach;
use App\Models\EntityStatus;
use App\Models\Follow;
use App\Models\Link;
use App\Models\User;
use App\Models\UserStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class OutreachPagesTest extends TestCase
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

    /** @return list<string> */
    private function routes(): array
    {
        return [route('outreach.todo'), route('outreach.coverage')];
    }

    #[Test]
    public function guest_is_sent_to_login(): void
    {
        foreach ($this->routes() as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }
    }

    #[Test]
    public function non_admin_gets_403(): void
    {
        $user = User::factory()->create(['user_status_id' => UserStatus::ACTIVE]);

        foreach ($this->routes() as $url) {
            $this->actingAs($user)->get($url)->assertForbidden();
        }
    }

    #[Test]
    public function admin_sees_todo_in_order(): void
    {
        $this->page('Quietville');
        $loud = $this->page('Loudhouse');
        for ($i = 0; $i < 3; $i++) {
            Follow::factory()->of($loud)->create();
        }

        $this->actingAs($this->admin())->get(route('outreach.todo'))
            ->assertOk()
            ->assertSeeInOrder(['Loudhouse', 'Quietville'])
            ->assertSee('loudhouse@example.test')
            ->assertSee('noindex');

        $this->actingAs($this->admin())->get(route('outreach.todo', ['channel' => 'instagram']))
            ->assertOk()
            ->assertDontSee('Quietville');
    }

    #[Test]
    public function an_unknown_channel_is_treated_as_any(): void
    {
        $this->page('Anywhere');

        $this->actingAs($this->admin())->get(route('outreach.todo', ['channel' => 'carrier-pigeon']))
            ->assertOk()
            ->assertSee('Anywhere');
    }

    #[Test]
    public function array_filters_on_the_todo_list_are_ignored(): void
    {
        $this->page('Arrayed');

        $this->actingAs($this->admin())
            ->get(route('outreach.todo').'?role[]=venue&tag[]=x&channel[]=email')
            ->assertOk()
            ->assertSee('Arrayed');
    }

    #[Test]
    public function coverage_shows_counts_and_both_lists(): void
    {
        $this->page('Emailed');
        $this->page('Gramonly', EntityStatus::ACTIVE, ['instagram_username' => 'gramonly'], false);
        $this->page('Unchecked', EntityStatus::ACTIVE, [], false)
            ->links()->attach(Link::create(['url' => 'https://a.test', 'text' => 'a']));
        $checked = $this->page('Checkednone', EntityStatus::ACTIVE, [], false);
        $checked->links()->attach(Link::create(['url' => 'https://b.test', 'text' => 'b']));
        EntityOutreach::for($checked)->update(['discovery_checked_at' => now(), 'discovery_status' => EntityOutreach::DISCOVERY_NONE]);
        $this->page('Nolinks', EntityStatus::ACTIVE, [], false);
        $failed = $this->page('Failedsearch', EntityStatus::ACTIVE, [], false);
        $failed->links()->attach(Link::create(['url' => 'https://c.test', 'text' => 'c']));
        EntityOutreach::for($failed)->update(['discovery_checked_at' => now(), 'discovery_status' => EntityOutreach::DISCOVERY_ERROR]);

        $this->actingAs($this->admin())->get(route('outreach.coverage'))
            ->assertOk()
            ->assertSee('Gramonly')
            ->assertSee('@gramonly')
            ->assertSeeInOrder(['Checkednone', 'Nolinks', 'Unchecked'])
            ->assertSee('Not checked')
            ->assertSee('Checked, none found')
            ->assertSee('Search failed')
            ->assertSee('No links')
            ->assertDontSee('Emailed')
            ->assertSee('noindex');
    }

    #[Test]
    public function unlisted_entity_is_never_shown(): void
    {
        $this->page('Hiddenone', EntityStatus::UNLISTED);
        $this->page('Hiddenig', EntityStatus::UNLISTED, ['instagram_username' => 'hiddenig'], false);
        $this->page('Hiddennone', EntityStatus::DRAFT, [], false);

        $admin = $this->admin();
        $this->actingAs($admin)->get(route('outreach.todo'))->assertOk()->assertDontSee('Hiddenone')->assertDontSee('Hiddenig');
        $this->actingAs($admin)->get(route('outreach.coverage'))
            ->assertOk()
            ->assertDontSee('Hiddenig')
            ->assertDontSee('Hiddennone');
    }

    private function coverageQueryCount(): int
    {
        $admin = $this->admin();
        $count = 0;
        DB::listen(function () use (&$count) {
            $count++;
        });
        $this->actingAs($admin)->get(route('outreach.coverage'))->assertOk();

        return $count;
    }

    private function coverageRows(string $prefix, int $n): void
    {
        for ($i = 0; $i < $n; $i++) {
            $this->page($prefix.'ig'.$i, EntityStatus::ACTIVE, ['instagram_username' => $prefix.'ig'.$i], false);
            $this->page($prefix.'no'.$i, EntityStatus::ACTIVE, [], false)
                ->links()->attach(Link::create(['url' => 'https://'.$prefix.$i.'.test', 'text' => 'x']));
        }
    }

    #[Test]
    public function coverage_query_count_does_not_grow_with_rows(): void
    {
        $this->coverageRows('a', 2);
        $this->coverageQueryCount(); // warm one-off caches
        $few = $this->coverageQueryCount();

        $this->coverageRows('b', 4);
        $many = $this->coverageQueryCount();

        $this->assertSame($few, $many);
    }
}
