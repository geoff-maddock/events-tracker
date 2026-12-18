<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use App\Models\Visibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The Event Grid page became "posters", a third option on the card view
 * switch (#2533): the old addresses redirect, and any list of event cards
 * offers the view.
 */
class PostersViewTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    #[DataProvider('oldAddresses')]
    public function test_an_old_grid_address_goes_to_the_same_list_as_posters(string $old, string $new): void
    {
        $this->get($old)->assertStatus(301)->assertRedirect($new);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function oldAddresses(): array
    {
        return [
            'the grid' => ['/events/grid', '/events?view=posters'],
            'with filters' => ['/events/grid?filters[name]=gig&limit=50', '/events?'.http_build_query(['filters' => ['name' => 'gig'], 'limit' => '50', 'view' => 'posters'])],
            'a tag' => ['/events/grid/tag/techno', '/events/tag/techno?view=posters'],
            'a year' => ['/events/grid/by-date/2026', '/events/by-date/2026?view=posters'],
            'a day' => ['/events/grid/by-date/2026/8/5', '/events/by-date/2026/8/5?view=posters'],
            'an entity' => ['/events/grid/related-to/some-band', '/events/related-to/some-band?view=posters'],
            'a type' => ['/events/grid/type/concert', '/events/type/concert?view=posters'],
            'a series' => ['/events/grid/series/some-night', '/events/series/some-night?view=posters'],
            'a shared filter' => ['/events/grid/apply-filter?filters[name]=gig', '/events/apply-filter?'.http_build_query(['filters' => ['name' => 'gig'], 'view' => 'posters'])],
        ];
    }

    public function test_anything_else_under_the_old_address_is_not_found(): void
    {
        // the base test case rethrows exceptions; a 404 here is the expected answer
        $this->withExceptionHandling();

        $this->get('/events/grid/whatever')->assertNotFound();
        $this->get('/events/grid/tag/a/b')->assertNotFound();
    }

    public function test_the_grid_routes_are_gone_and_nothing_links_to_the_page(): void
    {
        foreach (['events.grid', 'events.grid.tag', 'events.grid.byDate', 'events.grid.relatedto', 'events.grid.type', 'events.grid.series', 'events.grid.applyFilterFromUrl'] as $name) {
            $this->assertFalse(Route::has($name), $name);
        }

        foreach (['/events', '/help'] as $url) {
            $this->get($url)->assertOk()
                ->assertDontSee('Event Grid')
                ->assertDontSee('href="'.url('/events/grid'), false);
        }
    }

    public function test_lists_of_events_offer_posters_and_the_others_do_not(): void
    {
        Event::factory()->create(['visibility_id' => Visibility::VISIBILITY_PUBLIC, 'start_at' => now()->addDays(2)]);

        $this->get('/events')->assertOk()
            ->assertSee('data-card-view-set="list"', false)
            ->assertSee('data-card-view-set="grid"', false)
            ->assertSee('data-card-view-set="posters"', false);

        foreach (['/entities', '/series'] as $url) {
            $this->get($url)->assertOk()->assertDontSee('data-card-view-set="posters"', false);
        }
    }

    /**
     * The "make a poster" link is admin-only. It sits on public pages (home,
     * event, series, entity, tag), so its route() must be evaluated inside the
     * admin guard, never on every visit — a stale route cache after a deploy
     * once turned that unconditional route() into site-wide fatals for guests
     * (EVENTREPO-107 / -106 / -109). A guest must load the page and not see it.
     */
    public function test_the_poster_link_on_a_public_event_page_is_admin_only(): void
    {
        $event = Event::factory()->create([
            'visibility_id' => Visibility::VISIBILITY_PUBLIC,
            'start_at' => now()->addDays(2),
        ]);

        // a guest (and any non-admin) loads the page fine and sees no poster link
        $this->get('/events/'.$event->slug)->assertOk()->assertDontSee('data-poster-link', false);

        // an admin gets the link
        $admin = User::factory()->create();
        $admin->assignGroup('admin');
        $this->actingAs($admin)
            ->get('/events/'.$event->slug)->assertOk()->assertSee('data-poster-link', false);
    }

    public function test_a_list_in_date_order_names_each_day_on_its_first_card(): void
    {
        foreach ([['ZZ First', 2, 19], ['ZZ Second', 2, 21], ['ZZ Third', 3, 20]] as [$name, $days, $hour]) {
            Event::factory()->create([
                'name' => $name, 'visibility_id' => Visibility::VISIBILITY_PUBLIC,
                'start_at' => now()->addDays($days)->setTime($hour, 0), 'end_at' => null, 'door_at' => null,
            ]);
        }

        $byDate = $this->get('/events?sort=events.start_at&direction=asc')->assertOk()->getContent();
        // every card has a bar so the row stays level; only the first of a day names it
        $this->assertSame(3, substr_count($byDate, 'class="card-date-bar-tw'));
        $this->assertSame(1, substr_count($byDate, 'card-date-bar-empty-tw'));
        $this->assertSame(1, substr_count($byDate, now()->addDays(2)->format('D, M j, Y')));
        $this->assertSame(1, substr_count($byDate, now()->addDays(3)->format('D, M j, Y')));
        $this->assertStringContainsString('data-card="event"', $byDate);

        $byName = $this->get('/events?sort=events.name&direction=asc')->assertOk()->getContent();
        $this->assertSame(0, substr_count($byName, 'class="card-date-bar-tw'));
    }
}
