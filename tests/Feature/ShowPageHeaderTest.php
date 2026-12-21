<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\EntityStatus;
use App\Models\Event;
use App\Models\EventResponse;
use App\Models\Follow;
use App\Models\ResponseType;
use App\Models\Role;
use App\Models\Series;
use App\Models\User;
use App\Models\UserStatus;
use App\Models\Visibility;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The event, series and entity pages lead with the facts and the main action
 * (#2510): when and where under the title, then one filled button. The follow
 * and attend stars that used to sit beside the title are that button now.
 */
class ShowPageHeaderTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withExceptionHandling();
    }

    private function user(): User
    {
        return User::factory()->create(['user_status_id' => UserStatus::ACTIVE]);
    }

    private function event(array $attrs = []): Event
    {
        $venue = Entity::factory()->create(['entity_status_id' => EntityStatus::ACTIVE, 'name' => 'ZZ Header Hall']);

        return Event::factory()->create(array_merge([
            'visibility_id' => Visibility::VISIBILITY_PUBLIC,
            'venue_id' => $venue->id,
            'start_at' => Carbon::parse('2030-06-08 21:00:00'),
            'door_at' => Carbon::parse('2030-06-08 20:00:00'),
            'min_age' => 21,
            'presale_price' => 15,
            'door_price' => 20,
            'ticket_link' => 'https://tickets.example.com/zz',
            'primary_link' => null,
        ], $attrs));
    }

    /** The markup between a data-* marker and the end of that block's opening context. */
    private function section(string $html, string $marker, string $until): string
    {
        $start = strpos($html, $marker);
        $this->assertNotFalse($start, "{$marker} is missing");
        $end = strpos($html, $until, $start);

        return substr($html, $start, false === $end ? null : $end - $start);
    }

    public function test_an_event_page_leads_with_when_where_and_cost(): void
    {
        $event = $this->event();

        $html = $this->get(route('events.show', $event))->assertOk()->getContent();
        $facts = $this->section($html, 'data-event-facts', 'data-event-actions');

        $this->assertStringContainsString('Saturday, June 8th 2030', $facts);
        $this->assertStringContainsString('Doors 8:00 PM', $facts);
        $this->assertStringContainsString('Show 9:00 PM', $facts);
        $this->assertStringContainsString('ZZ Header Hall', $facts);
        $this->assertStringContainsString('21+', $facts);
        $this->assertStringContainsString('Presale:', $facts);
        $this->assertStringContainsString('Door:', $facts);

        // before the photo and the description, not in the sidebar
        $this->assertLessThan(strpos($html, '<!-- Event Details Card -->'), strpos($html, 'data-event-facts'));
    }

    public function test_a_guest_is_asked_if_they_are_going_and_tickets_step_back(): void
    {
        $event = $this->event();

        $html = $this->get(route('events.show', $event))->assertOk()->getContent();
        $actions = $this->section($html, 'data-event-actions', '</div>');

        // a guest's "I'm going" goes to sign in, then is done (#2578)
        $this->assertMatchesRegularExpression('/href="'.preg_quote(route('pending-action.start', ['action' => 'attend', 'type' => 'event', 'id' => $event->id]), '/').'"[^>]*class="[^"]*bg-primary[^"]*"/s', $actions);
        $this->assertStringContainsString("I'm going", $actions);
        $this->assertStringNotContainsString('data-method="post"', $actions);
        $this->assertMatchesRegularExpression('/href="'.preg_quote(route('clicktrack.event', ['id' => $event->id]), '/').'"[^>]*>\s*<i[^>]*><\/i>\s*Tickets/s', $actions);
        $this->assertStringContainsString('Add to calendar', $actions);
        $this->assertSame(1, substr_count($actions, ' bg-primary text-primary-foreground'));
    }

    public function test_a_member_is_asked_if_they_are_going_and_then_shown_that_they_are(): void
    {
        $event = $this->event();
        $user = $this->user();

        $html = $this->actingAs($user)->get(route('events.show', $event))->assertOk()->getContent();
        $actions = $this->section($html, 'data-event-actions', '</div>');

        $this->assertMatchesRegularExpression('/href="'.preg_quote(route('events.attend', ['id' => $event->id]), '/').'"[^>]*class="[^"]*bg-primary[^"]*"[^>]*data-method="post"/s', $actions);
        $this->assertStringContainsString("I'm going", $actions);
        // tickets steps back to an outline button: one filled button at a time
        $this->assertSame(1, substr_count($actions, ' bg-primary text-primary-foreground'));

        EventResponse::create(['event_id' => $event->id, 'user_id' => $user->id, 'response_type_id' => ResponseType::ATTENDING]);

        $html = $this->actingAs($user)->get(route('events.show', $event))->assertOk()->getContent();
        $actions = $this->section($html, 'data-event-actions', '</div>');

        $this->assertStringContainsString("You're going", $actions);
        $this->assertStringContainsString('href="'.route('events.unattend', ['id' => $event->id]).'"', $actions);
        $this->assertStringNotContainsString("I'm going", $actions);
    }

    public function test_an_event_without_extras_shows_no_empty_rows(): void
    {
        $event = $this->event([
            'venue_id' => null, 'door_at' => null, 'min_age' => null,
            'presale_price' => null, 'door_price' => null, 'ticket_link' => null,
        ]);

        $html = $this->get(route('events.show', $event))->assertOk()->getContent();
        $facts = $this->section($html, 'data-event-facts', 'data-event-actions');

        $this->assertStringContainsString('Saturday, June 8th 2030', $facts);
        $this->assertStringNotContainsString('Doors', $facts);
        $this->assertStringNotContainsString('bi-geo-alt', $facts);
        $this->assertStringNotContainsString('bi-ticket-perforated', $facts);
        $this->assertStringNotContainsString('Tickets', $this->section($html, 'data-event-actions', '</div>'));
    }

    public function test_a_series_page_leads_with_its_schedule_and_a_follow_button(): void
    {
        $series = Series::factory()->create(['visibility_id' => Visibility::VISIBILITY_PUBLIC, 'ticket_link' => null]);
        $user = $this->user();

        $html = $this->actingAs($user)->get(route('series.show', $series))->assertOk()->getContent();

        $this->assertStringContainsString($series->occurrenceType->name, $this->section($html, 'data-series-facts', 'data-series-actions'));
        $actions = $this->section($html, 'data-series-actions', '</div>');
        $this->assertMatchesRegularExpression('/href="'.preg_quote(route('series.follow', ['id' => $series->id]), '/').'"[^>]*data-method="post"/s', $actions);

        Follow::create(['object_type' => $series->getMorphClass(), 'object_id' => $series->id, 'user_id' => $user->id]);

        $html = $this->actingAs($user)->get(route('series.show', $series))->assertOk()->getContent();
        $actions = $this->section($html, 'data-series-actions', '</div>');
        $this->assertStringContainsString('Following', $actions);
        $this->assertStringContainsString('href="'.route('series.unfollow', ['id' => $series->id]).'"', $actions);
    }

    public function test_a_series_page_drops_rows_it_has_nothing_to_put_in(): void
    {
        $series = Series::factory()->create(['visibility_id' => Visibility::VISIBILITY_PUBLIC, 'founded_at' => null]);

        $this->get(route('series.show', $series))->assertOk()
            ->assertDontSee('Founded unknown')
            ->assertDontSee('Buy Tickets');
    }

    public function test_an_entity_page_counts_followers_in_plain_grammar_and_offers_follow(): void
    {
        $entity = Entity::factory()->create(['entity_status_id' => EntityStatus::ACTIVE]);
        $user = $this->user();

        $html = $this->get(route('entities.show', $entity))->assertOk()->getContent();
        $this->assertStringContainsString('0 followers', $this->section($html, 'data-entity-facts', '</div>'));
        $this->assertStringNotContainsString('No upcoming related events found.', $html);
        $this->assertStringContainsString('No upcoming events listed.', $html);

        Follow::create(['object_type' => $entity->getMorphClass(), 'object_id' => $entity->id, 'user_id' => $user->id]);

        $html = $this->actingAs($user)->get(route('entities.show', $entity))->assertOk()->getContent();
        $this->assertStringContainsString('1 follower', $this->section($html, 'data-entity-facts', '</div>'));
        $this->assertStringNotContainsString('1 followers', $html);
        $actions = $this->section($html, 'data-entity-actions', '</div>');
        $this->assertStringContainsString('Following', $actions);
        $this->assertStringContainsString('href="'.route('entities.unfollow', ['id' => $entity->id]).'"', $actions);
    }

    public function test_each_page_offers_a_share_button_to_guests(): void
    {
        $event = $this->event(['ticket_link' => null]);
        $series = Series::factory()->create(['visibility_id' => Visibility::VISIBILITY_PUBLIC, 'ticket_link' => null, 'primary_link' => null]);
        $entity = Entity::factory()->create(['entity_status_id' => EntityStatus::ACTIVE]);

        $pages = [
            'data-event-actions' => route('events.show', $event),
            'data-series-actions' => route('series.show', $series),
            'data-entity-actions' => route('entities.show', $entity),
        ];

        foreach ($pages as $marker => $url) {
            $actions = $this->section($this->get($url)->assertOk()->getContent(), $marker, '</div>');

            $this->assertMatchesRegularExpression('/<button[^>]*type="button"[^>]*data-share="[^"]+"/s', $actions, $marker);
        }
    }

    public function test_a_venue_nothing_is_known_about_has_no_facts_card(): void
    {
        $venue = Entity::factory()->create([
            'entity_status_id' => EntityStatus::ACTIVE,
            'facebook_username' => null,
            'twitter_username' => null,
            'instagram_username' => null,
        ]);
        $venue->roles()->attach(Role::where('slug', 'venue')->firstOrFail()->id);

        $this->get(route('entities.show', $venue))->assertOk()->assertDontSee('bi-clipboard-data');
    }

    public function test_the_sidebar_cards_share_one_padding(): void
    {
        $event = $this->event();
        $owner = User::find($event->created_by) ?? $this->user();

        // signed in as someone who can edit, so the upload card is there too
        $html = $this->actingAs($owner)->get(route('events.show', $event))->assertOk()->getContent();
        $sidebar = substr($html, strpos($html, '<!-- Event Details Card -->'));
        preg_match_all('/class="[^"]*rounded-lg border border-border bg-card shadow[^"]*"/', $sidebar, $cards);

        $this->assertNotEmpty($cards[0]);
        foreach ($cards[0] as $card) {
            $this->assertStringContainsString(' p-6', $card);
        }
    }

    public function test_a_venue_lists_its_social_links_once(): void
    {
        $venue = Entity::factory()->create([
            'entity_status_id' => EntityStatus::ACTIVE,
            'facebook_username' => null,
            'twitter_username' => null,
            'instagram_username' => 'zzvenuegram',
        ]);
        $venue->roles()->attach(Role::where('slug', 'venue')->firstOrFail()->id);

        $html = $this->get(route('entities.show', $venue))->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'href="https://instagram.com/zzvenuegram"'));
    }
}
