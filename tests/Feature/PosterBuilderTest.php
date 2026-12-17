<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\EntityStatus;
use App\Models\Event;
use App\Models\EventResponse;
use App\Models\Photo;
use App\Models\ResponseType;
use App\Models\User;
use App\Models\Visibility;
use App\Services\Posters\PosterBuilder;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Which events a poster holds and how it words them.
 */
class PosterBuilderTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-16 12:00:00'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function event(string $start, array $attributes = []): Event
    {
        return Event::factory()->create($attributes + ['start_at' => $start, 'end_at' => null, 'min_age' => null]);
    }

    private function attend(Event $event, int $people): void
    {
        foreach (User::factory()->count($people)->create() as $user) {
            EventResponse::create(['event_id' => $event->id, 'user_id' => $user->id, 'response_type_id' => ResponseType::ATTENDING]);
        }
    }

    private function withPhoto(Event $event): void
    {
        // made by hand: the factory copies fixture files into public storage
        $photo = new Photo(['name' => 'flyer', 'path' => 'photos/flyer-'.$event->id.'.jpg', 'thumbnail' => 'photos/tn-flyer-'.$event->id.'.jpg', 'caption' => 'flyer']);
        $photo->is_primary = 1;
        $photo->save();
        $event->addPhoto($photo);
    }

    /** @param array<int, int> $ids */
    private function build(array $ids): \App\Services\Posters\Poster
    {
        return (new PosterBuilder())->build(Event::query()->whereIn('events.id', $ids), 'This Weekend', "What's on", '/events', 'Events');
    }

    public function test_only_public_upcoming_events_are_counted(): void
    {
        $shown = collect(['2026-12-18 20:00:00', '2026-12-19 20:00:00', '2026-12-20 20:00:00'])->map(fn ($at) => $this->event($at));
        $private = $this->event('2026-12-19 21:00:00', ['visibility_id' => Visibility::VISIBILITY_PRIVATE]);
        $past = $this->event('2026-12-10 20:00:00');

        $poster = $this->build([...$shown->pluck('id'), $private->id, $past->id]);

        $this->assertSame(3, $poster->total);
        $this->assertSame(0, $poster->more);
        $this->assertEqualsCanonicalizing($shown->pluck('id')->all(), array_column($poster->featured, 'id'));
    }

    public function test_featured_are_ranked_by_attendance_then_photo_then_date_and_shown_by_date(): void
    {
        $popular = $this->event('2026-12-24 20:00:00');
        $this->attend($popular, 3);
        $liked = $this->event('2026-12-23 20:00:00');
        $this->attend($liked, 1);
        $flyerLate = $this->event('2026-12-22 20:00:00');
        $this->withPhoto($flyerLate);
        $flyerSoon = $this->event('2026-12-21 20:00:00');
        $this->withPhoto($flyerSoon);
        $plainSoon = $this->event('2026-12-17 20:00:00');
        $plainLate = $this->event('2026-12-18 20:00:00');

        $poster = $this->build([$popular->id, $liked->id, $flyerLate->id, $flyerSoon->id, $plainSoon->id, $plainLate->id]);

        $this->assertSame(
            [$plainSoon->id, $flyerSoon->id, $flyerLate->id, $liked->id, $popular->id],
            array_column($poster->featured, 'id')
        );
        $this->assertSame(6, $poster->total);
        $this->assertSame(1, $poster->more);
        $this->assertSame('Dec 17–24', $poster->range);
        $this->assertSame(['THU', '17', 'DEC', '8 PM'], [$poster->featured[0]['dow'], $poster->featured[0]['day'], $poster->featured[0]['month'], $poster->featured[0]['time']]);
        $this->assertNotNull($poster->featured[1]['photo']);
        $this->assertNull($poster->featured[0]['photo']);
    }

    public function test_an_unlisted_venue_is_not_named(): void
    {
        $hidden = Entity::factory()->venue()->create(['name' => 'Secret Basement', 'entity_status_id' => EntityStatus::UNLISTED]);
        $shown = Entity::factory()->venue()->create(['name' => 'Open Room']);
        $a = $this->event('2026-12-18 20:00:00', ['venue_id' => $hidden->id, 'min_age' => 21]);
        $b = $this->event('2026-12-19 20:00:00', ['venue_id' => $shown->id, 'min_age' => 0]);

        $poster = $this->build([$a->id, $b->id]);

        $this->assertNull($poster->featured[0]['venue']);
        $this->assertSame('21+', $poster->featured[0]['age']);
        $this->assertSame('Open Room', $poster->featured[1]['venue']);
        $this->assertNull($poster->featured[1]['age']);
        $this->assertStringNotContainsString('Secret Basement', serialize($poster));
    }

    public function test_long_names_wrap_to_three_lines_with_an_ellipsis(): void
    {
        $event = $this->event('2026-12-18 20:00:00', [
            'name' => 'An Extremely Long Night of Music With Many Many Bands and Friends and More Bands Again',
        ]);

        $lines = $this->build([$event->id])->featured[0]['lines'];

        $this->assertCount(3, $lines);
        $this->assertStringEndsWith('…', $lines[2]);
        foreach ($lines as $line) {
            $this->assertLessThanOrEqual(24, mb_strlen($line));
        }
    }

    public function test_picked_ids_drop_junk_and_cap_at_twelve(): void
    {
        $ids = (new PosterBuilder())->pickedIds('3,abc,3,,-4,1.5,'.implode(',', range(10, 60)));

        $this->assertCount(12, $ids);
        $this->assertSame([3, 10, 11], array_slice($ids, 0, 3));
        $this->assertSame([], (new PosterBuilder())->pickedIds(['x' => ['nested']]));
        $this->assertSame([], (new PosterBuilder())->pickedIds(null));
    }

    public function test_an_empty_list_is_an_empty_poster(): void
    {
        $poster = $this->build([]);

        $this->assertTrue($poster->isEmpty());
        $this->assertSame([], $poster->featured);
        $this->assertSame('', $poster->range);
        $this->assertSame('arcane-city-this-weekend.png', $poster->filename);
    }
}
