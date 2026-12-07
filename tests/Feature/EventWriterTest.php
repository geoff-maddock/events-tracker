<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Entity;
use App\Models\Event;
use App\Models\EventType;
use App\Models\Group;
use App\Models\User;
use App\Models\UserStatus;
use App\Models\Visibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The web form and the API write an event through the same service (#2407),
 * so what a write records does not depend on which one was used.
 */
class EventWriterTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private User $owner;

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withExceptionHandling();
        $this->owner = User::factory()->create(['user_status_id' => UserStatus::ACTIVE]);
        // an admin, so the write is by someone other than the owner
        $this->editor = User::factory()->create(['user_status_id' => UserStatus::ACTIVE]);
        $this->editor->groups()->attach(Group::where('name', 'admin')->firstOrFail()->id);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'ZZ Writer Event',
            'slug' => 'zz-writer-event',
            'short' => 'A short blurb.',
            'event_type_id' => EventType::first()->id,
            'visibility_id' => Visibility::VISIBILITY_PUBLIC,
            'start_at' => now()->addDays(10)->setTime(20, 0)->toDateTimeString(),
        ], $overrides);
    }

    private function event(array $attributes = []): Event
    {
        return Event::factory()->create(array_merge([
            'slug' => 'zz-writer-event', 'created_by' => $this->owner->id, 'updated_by' => null,
            'venue_id' => null, 'promoter_id' => null,
        ], $attributes));
    }

    private function write(string $via, Event $event, array $changes): void
    {
        match ($via) {
            'web' => $this->actingAs($this->editor)->put('/events/'.$event->slug, $this->payload($changes))->assertSessionHasNoErrors(),
            'put' => $this->actingAs($this->editor, 'sanctum')->putJson('/api/events/'.$event->slug, $this->payload($changes))->assertOk(),
            'patch' => $this->actingAs($this->editor, 'sanctum')->patchJson('/api/events/'.$event->slug, $changes)->assertOk(),
            default => $this->fail('unknown write path '.$via),
        };
    }

    /** @return array<string, array{string}> */
    public static function writes(): array
    {
        return ['web form' => ['web'], 'API put' => ['put'], 'API patch' => ['patch']];
    }

    #[DataProvider('writes')]
    public function test_an_update_records_who_made_it_and_keeps_the_owner(string $via): void
    {
        $event = $this->event();
        $logged = Activity::count();

        $this->write($via, $event, ['name' => 'ZZ Renamed']);

        $event->refresh();
        $this->assertSame('ZZ Renamed', $event->name);
        $this->assertSame($this->editor->id, $event->updated_by, 'who last changed it');
        $this->assertSame($this->owner->id, $event->created_by, 'the owner is unchanged');
        $this->assertSame($logged + 1, Activity::count(), 'one activity row per write');
    }

    #[DataProvider('writes')]
    public function test_an_update_keeps_the_venue_and_promoter_among_the_related_entities(string $via): void
    {
        $venue = Entity::factory()->create();
        $promoter = Entity::factory()->create();
        $other = Entity::factory()->create();
        $event = $this->event();

        // the related list names neither the venue nor the promoter
        $this->write($via, $event, ['venue_id' => $venue->id, 'promoter_id' => $promoter->id, 'entity_list' => [$other->id]]);

        $related = $event->entities()->pluck('entities.id')->sort()->values()->all();
        $this->assertSame([$venue->id, $promoter->id, $other->id], $related);
    }

    public function test_a_new_event_belongs_to_its_creator_on_both_paths(): void
    {
        $member = User::factory()->create(['user_status_id' => UserStatus::ACTIVE]);
        $venue = Entity::factory()->create();

        $this->actingAs($member)->post('/events', $this->payload(['slug' => 'zz-web-new', 'created_by' => $this->owner->id, 'venue_id' => $venue->id]))
            ->assertSessionHasNoErrors();
        $this->actingAs($member, 'sanctum')->postJson('/api/events', $this->payload(['slug' => 'zz-api-new', 'created_by' => $this->owner->id, 'venue_id' => $venue->id]))
            ->assertOk();

        foreach (['zz-web-new', 'zz-api-new'] as $slug) {
            $event = Event::where('slug', $slug)->firstOrFail();
            $this->assertSame($member->id, $event->created_by, $slug);
            $this->assertSame($member->id, $event->updated_by, $slug);
            $this->assertSame([$venue->id], $event->entities()->pluck('entities.id')->all(), $slug);
        }
    }

    public function test_a_null_list_means_an_empty_one(): void
    {
        $other = Entity::factory()->create();
        $nulls = ['tag_list' => null, 'entity_list' => null];

        $this->actingAs($this->editor, 'sanctum')->postJson('/api/events', $this->payload(['slug' => 'zz-null-lists'] + $nulls))->assertOk();

        $event = $this->event();
        $event->entities()->attach($other->id);
        $this->actingAs($this->editor, 'sanctum')->putJson('/api/events/'.$event->slug, $this->payload($nulls))->assertOk();

        $this->assertSame([], $event->entities()->pluck('entities.id')->all(), 'a full replacement with no list clears it');
    }

    /**
     * A time that names its zone is an instant; its digits were stored
     * unconverted, which put evening shows on the next day (#2531).
     */
    public function test_a_time_with_a_zone_is_stored_as_the_local_clock_time(): void
    {
        $this->actingAs($this->editor, 'sanctum')->postJson('/api/events', $this->payload([
            'slug' => 'zz-zoned',
            'start_at' => '2027-08-15T00:00:00Z',
            'door_at' => '2027-08-14T19:00:00-04:00',
            'end_at' => '2027-08-15T03:00:00.000000Z',
            'showings' => [['start_at' => '2027-08-16T00:00:00Z', 'end_at' => '2027-08-16T03:00:00Z']],
        ]))->assertOk();

        $event = Event::where('slug', 'zz-zoned')->firstOrFail();
        $this->assertSame('2027-08-14 20:00:00', $event->start_at->format('Y-m-d H:i:s'));
        $this->assertSame('2027-08-14 19:00:00', $event->door_at->format('Y-m-d H:i:s'));
        $this->assertSame('2027-08-14 23:00:00', $event->end_at->format('Y-m-d H:i:s'));
        $showing = $event->showings()->firstOrFail();
        $this->assertSame('2027-08-15 20:00:00', $showing->start_at->format('Y-m-d H:i:s'));
        $this->assertSame('2027-08-15 23:00:00', $showing->end_at->format('Y-m-d H:i:s'));

        $this->actingAs($this->editor, 'sanctum')->patchJson('/api/events/zz-zoned', ['start_at' => '2027-08-14T01:00:00Z'])->assertOk();
        $this->assertSame('2027-08-13 21:00:00', $event->fresh()->start_at->format('Y-m-d H:i:s'));
    }

    public function test_a_time_without_a_zone_is_stored_as_written(): void
    {
        $this->actingAs($this->editor, 'sanctum')->postJson('/api/events', $this->payload(['slug' => 'zz-plain', 'start_at' => '2027-08-14 20:00:00']))->assertOk();
        $this->actingAs($this->editor)->post('/events', $this->payload(['slug' => 'zz-form', 'start_at' => '2027-08-14T20:00']))->assertSessionHasNoErrors();

        foreach (['zz-plain', 'zz-form'] as $slug) {
            $this->assertSame('2027-08-14 20:00:00', Event::where('slug', $slug)->firstOrFail()->start_at->format('Y-m-d H:i:s'), $slug);
        }
    }

    #[DataProvider('seasons')]
    public function test_the_api_sends_the_real_instant_and_takes_it_back_unchanged(string $stored, string $sent): void
    {
        $event = $this->event(['start_at' => $stored, 'end_at' => null, 'door_at' => null]);

        $json = $this->actingAs($this->editor, 'sanctum')->getJson('/api/events/'.$event->slug)->assertOk()->json();
        $this->assertSame($sent, $json['start_at']);
        $this->assertSame($sent, $json['last_start_at']);

        $this->actingAs($this->editor, 'sanctum')->putJson('/api/events/'.$event->slug, $this->payload(['start_at' => $json['start_at']]))->assertOk();
        $this->assertSame($stored, $event->fresh()->start_at->format('Y-m-d H:i:s'));
    }

    public static function seasons(): array
    {
        return [
            // 8 PM in Pittsburgh is midnight UTC in summer and 1 AM UTC in winter
            'daylight time' => ['2027-08-14 20:00:00', '2027-08-15T00:00:00.000000Z'],
            'standard time' => ['2027-01-15 20:00:00', '2027-01-16T01:00:00.000000Z'],
        ];
    }
}
