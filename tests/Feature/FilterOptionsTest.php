<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\EntityStatus;
use App\Models\Group;
use App\Models\Role;
use App\Models\Series;
use App\Models\Tag;
use App\Models\User;
use App\Models\UserStatus;
use App\Models\Visibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * List pages carry only the chosen filter options; the rest of a list is
 * fetched when its dropdown is opened (#2593).
 */
class FilterOptionsTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withExceptionHandling();
    }

    private function makeEntity(string $name, string $status = 'Active'): Entity
    {
        $entity = Entity::factory()->create([
            'name' => $name,
            'slug' => str($name)->slug()->toString(),
            'entity_status_id' => EntityStatus::where('name', $status)->value('id'),
        ]);
        $entity->roles()->syncWithoutDetaching([Role::where('name', 'Venue')->value('id')]);

        return $entity;
    }

    /** @return array<string, array{string}> */
    public static function lists(): array
    {
        return [
            'tags' => ['tags/slug'],
            'venues by slug' => ['venues/slug'],
            'venues by name' => ['venues/name'],
            'promoters' => ['promoters/slug'],
            'entities by slug' => ['entities/slug'],
            'entities by name' => ['entities/name'],
            'series' => ['series/slug'],
        ];
    }

    #[DataProvider('lists')]
    public function test_a_guest_can_fetch_each_list(string $list): void
    {
        $this->getJson('/filter-options/'.$list)->assertOk()->assertHeader('Cache-Control', 'max-age=60, private');
    }

    public function test_rows_are_value_and_label_in_name_order(): void
    {
        Tag::factory()->create(['name' => 'Zz Second', 'slug' => 'zz-second']);
        Tag::factory()->create(['name' => 'Zz First', 'slug' => 'zz-first']);

        $rows = $this->getJson('/filter-options/tags/slug')->json();

        $this->assertSame([['zz-first', 'Zz First'], ['zz-second', 'Zz Second']], array_slice($rows, -2));
    }

    public function test_other_lists_are_not_offered(): void
    {
        foreach (['users/name', 'users/id', 'tags/id', 'series/id', 'nothing/slug'] as $list) {
            $this->getJson('/filter-options/'.$list)->assertNotFound();
        }
    }

    public function test_only_admins_get_unlisted_entities(): void
    {
        $this->makeEntity('Zz Unlisted Room', 'Unlisted');

        $this->getJson('/filter-options/venues/slug')->assertOk()->assertDontSee('Zz Unlisted Room');

        $admin = User::factory()->create(['user_status_id' => UserStatus::ACTIVE]);
        $admin->groups()->attach(Group::where('name', 'admin')->value('id'));

        $this->assertContains(
            ['zz-unlisted-room', 'Zz Unlisted Room'],
            $this->actingAs($admin->fresh())->getJson('/filter-options/venues/slug')->json()
        );
    }

    public function test_private_series_are_left_out(): void
    {
        Series::factory()->create([
            'name' => 'Zz Private Series',
            'slug' => 'zz-private-series',
            'visibility_id' => Visibility::VISIBILITY_PRIVATE,
        ]);

        $this->getJson('/filter-options/series/slug')->assertOk()->assertDontSee('Zz Private Series');
    }

    public function test_the_events_page_leaves_the_lists_out(): void
    {
        $this->makeEntity('Zz Quiet Room');
        Tag::factory()->create(['name' => 'Zz Quiet Tag', 'slug' => 'zz-quiet-tag']);

        $this->get('/events')
            ->assertOk()
            ->assertSee('data-options-url="'.route('filter-options', ['venues', 'slug']).'"', false)
            ->assertSee('data-options-url="'.route('filter-options', ['tags', 'slug']).'"', false)
            ->assertDontSee('value="zz-quiet-room"', false)
            ->assertDontSee('value="zz-quiet-tag"', false);
    }

    public function test_a_chosen_filter_is_in_the_page_with_its_name(): void
    {
        $this->makeEntity('Zz Chosen Room');
        $this->makeEntity('Zz Other Room');
        Tag::factory()->create(['name' => 'Zz Chosen Tag', 'slug' => 'zz-chosen-tag']);

        $this->get('/events?filters[venue]=zz-chosen-room&filters[tag][]=zz-chosen-tag')
            ->assertOk()
            ->assertSee('<option value="zz-chosen-room" selected>Zz Chosen Room</option>', false)
            ->assertSee('<option value="zz-chosen-tag" selected>Zz Chosen Tag</option>', false)
            ->assertSee('Venue: Zz Chosen Room')
            ->assertDontSee('value="zz-other-room"', false);
    }

    #[DataProvider('pages')]
    public function test_each_list_page_renders_with_its_lists_on_demand(string $url): void
    {
        $this->get($url)->assertOk()->assertSee('data-options-url=', false);
    }

    /** @return array<string, array{string}> */
    public static function pages(): array
    {
        return [
            'events' => ['/events'],
            'event photos' => ['/events/photos'],
            'calendar' => ['/calendar'],
            'series' => ['/series'],
            'entities' => ['/entities'],
            'threads' => ['/threads'],
            'photos' => ['/photos'],
        ];
    }

    public function test_the_member_pages_render_with_their_lists_on_demand(): void
    {
        // only admins pass the forum gate on /posts
        $admin = User::factory()->create(['user_status_id' => UserStatus::ACTIVE]);
        $admin->assignGroup('admin');
        $this->actingAs($admin->fresh());

        $this->get('/posts')->assertOk()->assertSee('data-options-url=', false);
        $this->get('/users/'.$admin->id.'/attending')->assertOk()->assertSee('data-options-url=', false);
    }
}
