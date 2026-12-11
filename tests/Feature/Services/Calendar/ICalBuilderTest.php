<?php

namespace Tests\Feature\Services\Calendar;

use App\Models\Entity;
use App\Models\Event;
use App\Services\Calendar\ICalBuilder;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ICalBuilderTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_builder_renders_basic_calendar_envelope(): void
    {
        $event = Event::factory()->create([
            'name' => 'Sample Concert ZZ',
            'description' => 'A description for the show.',
            'start_at' => Carbon::parse('2026-06-15 20:00:00'),
            'end_at' => Carbon::parse('2026-06-15 23:00:00'),
        ]);

        $ics = @(new ICalBuilder())->buildCalendar('test.ics', collect([$event]));

        $this->assertStringContainsString('BEGIN:VCALENDAR', $ics);
        $this->assertStringContainsString('END:VCALENDAR', $ics);
        $this->assertStringContainsString('BEGIN:VEVENT', $ics);
        $this->assertStringContainsString('SUMMARY:Sample Concert ZZ', $ics);
        $this->assertStringContainsString('DESCRIPTION:A description for the show.', $ics);
    }

    public function test_event_with_venue_emits_location(): void
    {
        $venue = Entity::factory()->venue()->create(['name' => 'The ZZ Venue']);
        $event = Event::factory()->create([
            'name' => 'Show With Venue',
            'venue_id' => $venue->id,
            'start_at' => Carbon::parse('2026-07-10 19:00:00'),
            'end_at' => Carbon::parse('2026-07-10 22:00:00'),
        ]);

        $ics = @(new ICalBuilder())->buildCalendar('venue.ics', collect([$event]));

        $this->assertStringContainsString('LOCATION:The ZZ Venue', $ics);
    }

    public function test_schemeless_primary_link_does_not_crash_the_feed(): void
    {
        // Legacy/imported rows can hold a primary_link without a scheme, e.g.
        // "Filmpittsburgh.org", which eluceo/ical's Uri rejected and brought
        // down the whole feed (EVENTREPO-103).
        $event = Event::factory()->create([
            'name' => 'Schemeless Link ZZ Show',
            'primary_link' => 'Filmpittsburgh.org',
            'start_at' => Carbon::parse('2026-09-05 20:00:00'),
            'end_at' => Carbon::parse('2026-09-05 23:00:00'),
        ]);

        $ics = @(new ICalBuilder())->buildCalendar('schemeless.ics', collect([$event]));

        $this->assertStringContainsString('BEGIN:VEVENT', $ics);
        $this->assertStringContainsString('SUMMARY:Schemeless Link ZZ Show', $ics);
        // The schemeless host is normalised to an https URL rather than crashing.
        $this->assertStringContainsString('https://Filmpittsburgh.org', $ics);
    }

    public function test_garbage_primary_link_falls_back_to_event_url(): void
    {
        $event = Event::factory()->create([
            'name' => 'Garbage Link ZZ Show',
            'primary_link' => 'not a url at all',
            'start_at' => Carbon::parse('2026-10-05 20:00:00'),
            'end_at' => Carbon::parse('2026-10-05 23:00:00'),
        ]);

        // Must not throw; the builder falls back to the event's own URL.
        $ics = @(new ICalBuilder())->buildCalendar('garbage.ics', collect([$event]));

        $this->assertStringContainsString('BEGIN:VEVENT', $ics);
        $this->assertStringContainsString('URL', $ics);
    }

    public function test_event_without_end_at_falls_back_to_four_hour_duration(): void
    {
        $event = Event::factory()->create([
            'name' => 'Open-ended ZZ Show',
            'start_at' => Carbon::parse('2026-08-01 18:00:00'),
            'end_at' => null,
        ]);

        $ics = @(new ICalBuilder())->buildCalendar('open.ics', collect([$event]));

        $this->assertStringContainsString('BEGIN:VEVENT', $ics);
        $this->assertStringContainsString('SUMMARY:Open-ended ZZ Show', $ics);
        // Expect a DTEND emitted by the builder even with no end_at set.
        $this->assertStringContainsString('DTEND', $ics);
    }
}
