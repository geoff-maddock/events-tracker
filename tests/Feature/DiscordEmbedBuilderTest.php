<?php

namespace Tests\Feature;

use App\Models\DiscordTarget;
use App\Models\Event;
use App\Models\Entity;
use App\Models\Tag;
use App\Services\Calendar\ICalBuilder;
use App\Services\EventTime;
use App\Services\Integrations\Discord\DiscordEmbedBuilder;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Event → Discord embed rendering (issue #2058).
 *
 * The highest-value assertions here are the negative ones. Discord answers an
 * empty or over-long field with an opaque 400 that names no field, so an event
 * missing a venue or a ticket link must omit those keys entirely rather than
 * send a blank string. A bug of that shape is invisible until it reaches
 * production and then impossible to diagnose from the response.
 */
class DiscordEmbedBuilderTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function builder(): DiscordEmbedBuilder
    {
        return new DiscordEmbedBuilder;
    }

    /**
     * @return array<string, mixed>
     */
    private function embedFor(Event $event, ?DiscordTarget $target = null): array
    {
        $payload = $this->builder()->forEvent($event, $target ?? DiscordTarget::factory()->create());

        return $payload['embeds'][0];
    }

    /**
     * @param  array<string, mixed>  $embed
     * @return array<int, string>
     */
    private function fieldNames(array $embed): array
    {
        return array_column($embed['fields'] ?? [], 'name');
    }

    private function whenField(Event $event): string
    {
        $embed = $this->embedFor($event);

        return $embed['fields'][array_search('When', $this->fieldNames($embed), true)]['value'];
    }

    public function test_it_links_to_the_slug_url_not_the_id(): void
    {
        $event = Event::factory()->create(['name' => 'Warehouse Night']);

        $embed = $this->embedFor($event);

        $this->assertSame('Warehouse Night', $embed['title']);
        $this->assertStringContainsString('/events/'.$event->slug, $embed['url']);
        $this->assertStringNotContainsString('/events/'.$event->id, $embed['url']);
    }

    public function test_an_event_without_a_venue_omits_the_field_entirely(): void
    {
        $event = Event::factory()->create(['venue_id' => null]);

        $embed = $this->embedFor($event);

        // Not "present but empty" — Discord 400s on an empty field value.
        $this->assertNotContains('Where', $this->fieldNames($embed));

        foreach ($embed['fields'] as $field) {
            $this->assertNotSame('', trim($field['value']));
        }
    }

    public function test_an_event_without_a_ticket_link_omits_the_field(): void
    {
        $withLink = Event::factory()->create(['ticket_link' => 'https://tickets.example.com/abc']);
        $without = Event::factory()->create(['ticket_link' => null]);

        $this->assertContains('Tickets', $this->fieldNames($this->embedFor($withLink)));
        $this->assertNotContains('Tickets', $this->fieldNames($this->embedFor($without)));
    }

    public function test_an_unpriced_event_omits_the_price_field(): void
    {
        $unknown = Event::factory()->create(['presale_price' => null, 'door_price' => null]);
        $this->assertNotContains('Price', $this->fieldNames($this->embedFor($unknown)));

    }

    public function test_a_free_event_says_so(): void
    {
        // a price of 0 is stored and shown as free, not as "no price" (#2261)
        $free = Event::factory()->create(['presale_price' => 0, 'door_price' => 0]);
        $embed = $this->embedFor($free);

        $this->assertSame('Free', $embed['fields'][array_search('Price', $this->fieldNames($embed), true)]['value']);
    }

    public function test_both_prices_render_together(): void
    {
        $event = Event::factory()->create(['presale_price' => 15, 'door_price' => 20]);

        $embed = $this->embedFor($event);
        $price = $embed['fields'][array_search('Price', $this->fieldNames($embed), true)]['value'];

        $this->assertSame('$15 presale / $20 door', $price);
    }

    public function test_the_date_uses_a_viewer_local_timestamp(): void
    {
        $event = Event::factory()->create();

        // Not $event->start_at->timestamp. The model casts with the app's
        // fixed-offset 'Etc/GMT+5' zone, which names an instant an hour late
        // whenever daylight saving is in effect.
        $this->assertStringContainsString(
            '<t:'.EventTime::startsAt($event)->timestamp.':F>',
            $this->whenField($event)
        );
    }

    public function test_a_summer_start_time_is_not_an_hour_late(): void
    {
        // The regression this guards is silent: the embed is well-formed and
        // Discord renders it happily, an hour after the show started.
        $event = Event::factory()->create(['start_at' => '2026-08-15 20:00:00', 'door_at' => null]);

        // 2026-08-15 20:00 EDT (-04:00) === 2026-08-16T00:00:00Z.
        $this->assertStringContainsString('<t:1786838400:F>', $this->whenField($event));
        $this->assertStringNotContainsString(
            '<t:'.$event->start_at->timestamp.':F>',
            $this->whenField($event)
        );
    }

    public function test_a_winter_start_time_is_unchanged(): void
    {
        // Outside daylight saving the app's zone is already correct, so the
        // fix must be a no-op rather than an hour in the other direction.
        $event = Event::factory()->create(['start_at' => '2026-01-15 20:00:00', 'door_at' => null]);

        // 2026-01-15 20:00 EST (-05:00) === 2026-01-16T01:00:00Z. Here the
        // app's fixed-offset zone happens to be right, so both agree.
        $this->assertStringContainsString('<t:1768525200:F>', $this->whenField($event));
        $this->assertSame($event->start_at->timestamp, EventTime::startsAt($event)->timestamp);
    }

    public function test_the_embed_timestamp_and_the_ical_export_agree(): void
    {
        // Two of our own outputs for one event. They disagreed by an hour for
        // eight months of the year, which is how the bug was found.
        $event = Event::factory()->create(['start_at' => '2026-08-15 20:00:00', 'end_at' => null]);

        $ics = @(new ICalBuilder)->buildCalendar('dst.ics', collect([$event]));
        $embed = $this->embedFor($event);

        $this->assertStringContainsString('DTSTART;TZID=America/New_York:20260815T200000', $ics);
        $this->assertSame('2026-08-15T20:00:00-04:00', $embed['timestamp']);
    }

    public function test_the_doors_time_resolves_in_the_same_zone(): void
    {
        $event = Event::factory()->create([
            'start_at' => '2026-08-15 20:00:00',
            'door_at' => '2026-08-15 19:00:00',
        ]);

        $this->assertStringContainsString('Doors <t:1786834800:t>', $this->whenField($event));
    }

    public function test_the_digest_line_uses_a_corrected_timestamp(): void
    {
        $target = DiscordTarget::factory()->create();
        $event = Event::factory()->create(['start_at' => '2026-08-15 20:00:00']);

        $payload = $this->builder()->forDigest(
            $target,
            collect([$event]),
            Carbon::parse('2026-08-10'),
            Carbon::parse('2026-08-17'),
        );

        $this->assertStringContainsString('<t:1786838400:D>', $payload['embeds'][0]['description']);
    }

    public function test_over_long_content_is_clamped_rather_than_rejected(): void
    {
        // Assigned in memory rather than saved: the DB columns are narrower
        // than Discord's limits, so a persisted row can't reach them.
        $event = Event::factory()->create();
        $event->name = Str::random(400);
        $event->short = Str::random(5000);

        $embed = $this->embedFor($event);

        $this->assertLessThanOrEqual(256, mb_strlen($embed['title']));
        $this->assertLessThanOrEqual(4096, mb_strlen($embed['description']));
        $this->assertLessThanOrEqual(25, count($embed['fields']));
    }

    public function test_tags_become_the_footer(): void
    {
        $event = Event::factory()->create();
        $event->tags()->attach(Tag::factory()->create(['name' => 'techno'])->id);

        $embed = $this->embedFor($event->fresh());

        $this->assertStringContainsString('techno', $embed['footer']['text']);
    }

    public function test_an_event_with_no_tags_omits_the_footer(): void
    {
        $event = Event::factory()->create();

        $this->assertArrayNotHasKey('footer', $this->embedFor($event));
    }

    public function test_target_presentation_overrides_are_applied(): void
    {
        $target = DiscordTarget::factory()->create([
            'mention' => '@here',
            'username' => 'Show Bot',
            'embed_color' => 0x00FF00,
        ]);

        $payload = $this->builder()->forEvent(Event::factory()->create(), $target);

        $this->assertSame('@here', $payload['content']);
        $this->assertSame('Show Bot', $payload['username']);
        $this->assertSame(0x00FF00, $payload['embeds'][0]['color']);
    }

    public function test_the_digest_lists_events_within_the_description_limit(): void
    {
        $events = Event::factory()->count(3)->create();
        $target = DiscordTarget::factory()->create();

        $payload = $this->builder()->forDigest(
            $target,
            $events,
            now(),
            now()->addWeek(),
        );

        $description = $payload['embeds'][0]['description'];

        foreach ($events as $event) {
            $this->assertStringContainsString('/events/'.$event->slug, $description);
        }

        $this->assertLessThanOrEqual(4096, mb_strlen($description));
    }

    public function test_the_digest_truncates_on_whole_lines(): void
    {
        // 200 events cannot fit in 4096 characters; the description must stop
        // between entries rather than mid-link, which would render as broken
        // markdown in the channel.
        $events = Event::factory()->count(200)->create();

        $payload = $this->builder()->forDigest(
            DiscordTarget::factory()->create(),
            $events,
            now(),
            now()->addWeek(),
        );

        $description = $payload['embeds'][0]['description'];

        $this->assertLessThanOrEqual(4096, mb_strlen($description));

        foreach (explode("\n", $description) as $line) {
            $this->assertSame(
                substr_count($line, '['),
                substr_count($line, ']('),
                'A digest line was cut mid-link: '.$line
            );
        }
    }

    public function test_a_digest_entry_carries_a_summary_and_linked_tags(): void
    {
        $event = Event::factory()->create(['short' => 'Goth and industrial DJs until 2am.']);
        $event->tags()->attach(Tag::factory()->create(['name' => 'techno', 'slug' => 'techno'])->id);

        $description = $this->digestDescription($event->fresh());

        $this->assertStringContainsString('-# Goth and industrial DJs until 2am. · [techno](', $description);
        $this->assertStringContainsString('/tags/techno?', $description);
    }

    public function test_a_digest_entry_lists_at_most_four_tags(): void
    {
        $event = Event::factory()->create();

        foreach (['one', 'two', 'three', 'four', 'five'] as $name) {
            $event->tags()->attach(Tag::factory()->create(['name' => $name, 'slug' => $name])->id);
        }

        $description = $this->digestDescription($event->fresh());

        $this->assertStringContainsString('/tags/four?', $description);
        $this->assertStringNotContainsString('/tags/five', $description);
    }

    public function test_a_digest_summary_is_flattened_to_one_line_and_truncated(): void
    {
        // A newline would end the subtext block, dropping the tags out of it
        // and leaving a stray line mid-roundup.
        $event = Event::factory()->create();
        $event->tags()->attach(Tag::factory()->create(['name' => 'techno', 'slug' => 'techno'])->id);

        // Assigned in memory: the column is narrower than the summary cap, so
        // a persisted row cannot exercise the truncation.
        $event = $event->fresh();
        $event->short = "Two rooms\nof techno ".str_repeat('and more ', 40);

        $subtext = $this->digestSubtext($event);

        $this->assertStringContainsString('Two rooms of techno', $subtext);
        $this->assertStringContainsString('/tags/techno?', $subtext);
        // the summary's 140, a tag and its link's campaign tags
        $this->assertLessThanOrEqual(260, mb_strlen($subtext));
    }

    public function test_a_digest_entry_with_nothing_to_add_stays_a_single_line(): void
    {
        $event = Event::factory()->create(['short' => '', 'description' => '']);

        $this->assertStringNotContainsString('-# ', $this->digestDescription($event));
    }

    /**
     * A max_events roundup, built from fixed-length data so its size is the same
     * every run (#2194: random faker names made this flaky).
     *
     * @return \Illuminate\Support\Collection<int, Event>
     */
    private function roundupEvents(int $nameLength): \Illuminate\Support\Collection
    {
        $venue = Entity::factory()->create(['name' => 'The Rex Theater Ballroom']);
        $tags = Tag::factory()->count(4)->sequence(fn ($s) => ['name' => 'Roundup Tag '.$s->index])->create();
        $events = collect();

        foreach (range(1, (int) config('discord.digest.max_events', 25)) as $i) {
            $name = substr(sprintf('Zz Roundup %02d ', $i).str_repeat('w/ Lineup Name ', 20), 0, $nameLength);
            $event = Event::factory()->create([
                'name' => $name, 'slug' => Str::slug($name), 'venue_id' => $venue->id,
                'door_price' => 20, 'presale_price' => 15, 'start_at' => now()->addDays($i % 7 + 1),
            ]);
            $event->tags()->attach($tags->pluck('id')->all());
            $events->push(tap($event->fresh(), fn (Event $fresh) => $fresh->short = str_repeat('Summary text ', 11)));
        }

        return $events;
    }

    private function roundupDescription(\Illuminate\Support\Collection $events): string
    {
        return $this->builder()->forDigest(DiscordTarget::factory()->create(), $events, now(), now()->addWeek())['embeds'][0]['description'];
    }

    public function test_a_full_roundup_shortens_entries_rather_than_dropping_events(): void
    {
        // max_events worth of detail-heavy entries overruns 4096 characters.
        // Every event must still be listed — a roundup missing the back half
        // of the week is worse than one with clipped summaries.
        $events = $this->roundupEvents(14);

        $description = $this->roundupDescription($events);

        $this->assertLessThanOrEqual(4096, mb_strlen($description));
        foreach ($events as $event) {
            $this->assertStringContainsString('/events/'.$event->slug.'?utm_source=discord)', $description);
        }
    }

    public function test_a_roundup_of_long_event_names_still_lists_every_event(): void
    {
        // Long lineup names repeat in the slug URL, so even bare headlines used
        // to overrun the limit and drop the end of the week. The compact
        // headlines shorten the name and link by id instead.
        $events = $this->roundupEvents(120);

        $description = $this->roundupDescription($events);

        $this->assertLessThanOrEqual(4096, mb_strlen($description));
        foreach ($events as $event) {
            $this->assertStringContainsString(route('events.show', $event->id).'?utm_source=discord)', $description);
        }
        $this->assertStringContainsString('…', $description);
    }

    private function digestDescription(Event $event): string
    {
        $payload = $this->builder()->forDigest(
            DiscordTarget::factory()->create(),
            collect([$event]),
            now(),
            now()->addWeek(),
        );

        return $payload['embeds'][0]['description'];
    }

    /**
     * The subtext line of a one-event digest.
     */
    private function digestSubtext(Event $event): string
    {
        $lines = array_values(array_filter(
            explode("\n", $this->digestDescription($event)),
            fn (string $line): bool => str_starts_with($line, '-# ')
        ));

        $this->assertCount(1, $lines, 'Expected exactly one subtext line.');

        return $lines[0];
    }

    public function test_a_test_message_carries_no_mention(): void
    {
        $target = DiscordTarget::factory()->create(['mention' => '@everyone']);

        $payload = $this->builder()->forTest($target);

        // Pinging a whole server to check a webhook works would be rude.
        $this->assertArrayNotHasKey('content', $payload);
        $this->assertStringContainsString($target->name, $payload['embeds'][0]['description']);
    }
}
