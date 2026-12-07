<?php

namespace Tests\Feature;

use App\Models\Blog;
use App\Models\Event;
use App\Models\Series;
use App\Models\Tag;
use App\Models\User;
use App\Models\Visibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * The result count, per-page and order selects and page links above a list are
 * the <x-list-toolbar> component (#2410, #2513).
 */
class ListToolbarTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withExceptionHandling();
    }

    public function test_the_list_pages_render_the_toolbar_above_and_below_the_list(): void
    {
        // the events grid and the series list only show the toolbar when they have rows
        Series::factory()->create(['visibility_id' => Visibility::VISIBILITY_PUBLIC, 'cancelled_at' => null]);
        Event::factory()->create(['visibility_id' => Visibility::VISIBILITY_PUBLIC, 'start_at' => now()->addDays(2)]);

        foreach (['/events', '/events/grid', '/events/photos', '/entities', '/series', '/tags', '/blogs'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();

            $this->assertSame(2, substr_count($html, 'name="limit" aria-label="Results per page"'), $url);
            // one order select; the sort and direction it stands for travel as hidden inputs
            $this->assertSame(2, substr_count($html, 'aria-label="Order" data-list-order'), $url);
            $this->assertSame(2, substr_count($html, '<input type="hidden" name="sort"'), $url);
            $this->assertSame(2, substr_count($html, '<input type="hidden" name="direction"'), $url);
            $this->assertStringNotContainsString('<select name="sort"', $html, $url);
            $this->assertStringNotContainsString('<select name="direction"', $html, $url);
            $this->assertStringContainsString('>Showing</span>', $html, $url);
        }

        $this->get('/threads')->assertOk()->assertSee('data-list-order', false)
            ->assertDontSee('Show All Threads')->assertDontSee('Show Paged Threads');
    }

    public function test_the_order_select_names_each_order_by_what_comes_first(): void
    {
        $html = $this->get('/events')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<option value="events\.start_at\|asc"[^>]*>Soonest first</', $html);
        $this->assertMatchesRegularExpression('/<option value="events\.start_at\|desc"[^>]*>Latest first</', $html);
        $this->assertMatchesRegularExpression('/<option value="events\.name\|asc"[^>]*>Name A–Z</', $html);
        $this->assertStringNotContainsString('>asc<', $html);
        $this->assertStringNotContainsString('>desc<', $html);

        // the applied order is the selected option, and what the hidden inputs hold
        $html = $this->get('/events?sort=events.name&direction=desc')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<option value="events\.name\|desc" selected>Name Z–A</', $html);
        $this->assertStringContainsString('<input type="hidden" name="sort" value="events.name">', $html);
        $this->assertStringContainsString('<input type="hidden" name="direction" value="desc">', $html);
    }

    public function test_a_table_list_keeps_ids_and_slugs_for_admins(): void
    {
        $blog = Blog::factory()->create(['name' => 'Zzblogname', 'slug' => 'zzblogslug', 'visibility_id' => Visibility::VISIBILITY_PUBLIC]);

        $html = $this->get('/blogs')->assertOk()->assertSee('Zzblogname')->getContent();
        $this->assertStringContainsString('class="list-table-tw"', $html);
        $this->assertStringContainsString('data-label="Created"', $html);
        $this->assertStringNotContainsString('data-label="ID"', $html);
        $this->assertStringNotContainsString('data-label="Slug"', $html);
        $this->assertStringNotContainsString('>Slug</th>', $html);

        $admin = User::factory()->create();
        $admin->assignGroup('admin');
        $html = $this->actingAs($admin)->get('/blogs')->assertOk()->getContent();
        $this->assertStringContainsString('data-label="ID"', $html);
        $this->assertStringContainsString('data-label="Slug"', $html);
        $this->assertStringContainsString('>Slug</th>', $html);
    }

    public function test_the_footer_is_pushed_to_the_bottom_of_a_short_page(): void
    {
        $html = $this->get('/login')->assertOk()->getContent();

        // <main> scrolls and spans the column; the capped, centred content inside it pushes the footer down
        preg_match('/<main id="main-content"[^>]*class="([^"]*)"/', $html, $main);
        $this->assertStringContainsString('overflow-y-auto', $main[1]);
        $this->assertStringContainsString('flex flex-col', $main[1]);
        $this->assertStringNotContainsString('max-w-', $main[1]);
        // and holds its sr-only labels, which would otherwise make the window scroll as well
        $this->assertMatchesRegularExpression('/(^| )relative( |$)/', $main[1]);
        $this->assertMatchesRegularExpression('/<main id="main-content"[^>]*>\s*<div class="flex-1 w-full min-w-0 max-w-\[2400px\] mx-auto[^"]*flex flex-col">\s*<div class="flex-1 w-full min-w-0">/s', $html);
    }

    public function test_the_toolbar_marks_the_chosen_sort_and_the_current_page(): void
    {
        Tag::factory()->count(30)->create();

        $html = $this->get('/tags?limit=10&sort=created_at&direction=desc&page=2')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<option value="10" selected>/', $html);
        $this->assertMatchesRegularExpression('/<option value="created_at\|desc" selected>Recently added</', $html);
        $this->assertMatchesRegularExpression('/<nav aria-label="Pages"/', $html);
        $this->assertMatchesRegularExpression('/aria-current="page"[^>]*>2<\/a>/', $html);
    }

    public function test_the_tag_toolbar_carries_the_search_with_a_sort_change(): void
    {
        $html = $this->get('/tags?search=zz')->assertOk()->getContent();

        $this->assertSame(2, substr_count($html, '<input type="hidden" name="search" value="zz">'));

        // and the filters of this GET-filtered list
        $html = $this->get('/tags?filters[display_type]=all')->assertOk()->getContent();
        $this->assertSame(2, substr_count($html, '<input type="hidden" name="filters[display_type]" value="all">'));
        $this->assertStringNotContainsString('name="search" value=""', $html);
    }

    public function test_no_view_keeps_its_own_copy_of_the_toolbar(): void
    {
        foreach (Finder::create()->files()->in(resource_path('views'))->name('index-sort-pagination*') as $file) {
            $this->fail($file->getRelativePathname().' should be <x-list-toolbar>');
        }

        // nor its own per-page, sort or direction select (#2513)
        foreach (Finder::create()->files()->in(resource_path('views'))->name('*.blade.php')->notPath('components/list-toolbar.blade.php') as $file) {
            $this->assertDoesNotMatchRegularExpression('/<select name="(limit|sort|direction)"/', $file->getContents(), $file->getRelativePathname());
        }

        $this->assertFileExists(resource_path('views/components/list-toolbar.blade.php'));
    }
}
