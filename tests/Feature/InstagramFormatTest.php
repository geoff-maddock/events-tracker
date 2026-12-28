<?php

namespace Tests\Feature;

use App\Services\Integrations\InstagramCaption;
use App\Models\Event;
use App\Models\Entity;
use App\Models\EntityStatus;
use App\Models\EventType;
use App\Models\User;
use App\Models\Visibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InstagramFormatTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    /**
     * Test that the event caption includes additional handles from config.
     *
     * @return void
     */
    public function test_event_instagram_format_includes_additional_handles()
    {
        // Set the config value
        config(['app.instagram_additional_handles' => '@pgh.events,@another.handle']);

        $user = User::factory()->create();
        $eventType = EventType::first();
        $visibility = Visibility::first();

        $event = Event::factory()->create([
            'name' => 'Test Event',
            'slug' => 'test-event',
            'short' => 'A test event',
            'created_by' => $user->id,
            'updated_by' => $user->id,
            'event_type_id' => $eventType->id,
            'visibility_id' => $visibility->id,
        ]);

        $format = InstagramCaption::forEvent($event);

        $this->assertStringContainsString('@pgh.events', $format);
        $this->assertStringContainsString('@another.handle', $format);
    }

    /**
     * Test that the event caption works without additional handles.
     *
     * @return void
     */
    public function test_event_instagram_format_works_without_additional_handles()
    {
        // Set the config value to empty
        config(['app.instagram_additional_handles' => '']);

        $user = User::factory()->create();
        $eventType = EventType::first();
        $visibility = Visibility::first();

        $event = Event::factory()->create([
            'name' => 'Test Event',
            'slug' => 'test-event',
            'short' => 'A test event',
            'created_by' => $user->id,
            'updated_by' => $user->id,
            'event_type_id' => $eventType->id,
            'visibility_id' => $visibility->id,
        ]);

        $format = InstagramCaption::forEvent($event);

        // Should still generate a valid format
        $this->assertNotEmpty($format);
        $this->assertStringContainsString('Test Event', $format);
    }

    /**
     * Test that the event caption handles whitespace in config.
     *
     * @return void
     */
    public function test_event_instagram_format_handles_whitespace()
    {
        // Set the config value with extra whitespace
        config(['app.instagram_additional_handles' => ' @pgh.events , @another.handle ']);

        $user = User::factory()->create();
        $eventType = EventType::first();
        $visibility = Visibility::first();

        $event = Event::factory()->create([
            'name' => 'Test Event',
            'slug' => 'test-event',
            'short' => 'A test event',
            'created_by' => $user->id,
            'updated_by' => $user->id,
            'event_type_id' => $eventType->id,
            'visibility_id' => $visibility->id,
        ]);

        $format = InstagramCaption::forEvent($event);

        $this->assertStringContainsString('@pgh.events', $format);
        $this->assertStringContainsString('@another.handle', $format);
    }

    /**
     * Test that the entity caption includes additional handles from config.
     *
     * @return void
     */
    public function test_entity_instagram_format_includes_additional_handles()
    {
        // Set the config value
        config(['app.instagram_additional_handles' => '@pgh.events,#pittsburgh']);

        $user = User::factory()->create();

        $entity = Entity::factory()->create([
            'name' => 'Test Venue',
            'slug' => 'test-venue',
            'description' => 'A test venue',
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        $format = InstagramCaption::forEntity($entity);

        $this->assertStringContainsString('@pgh.events', $format);
        $this->assertStringContainsString('#pittsburgh', $format);
    }

    /**
     * Test that the entity caption works without additional handles.
     *
     * @return void
     */
    public function test_entity_instagram_format_works_without_additional_handles()
    {
        // Set the config value to empty
        config(['app.instagram_additional_handles' => '']);

        $user = User::factory()->create();

        $entity = Entity::factory()->create([
            'name' => 'Test Venue',
            'slug' => 'test-venue',
            'description' => 'A test venue',
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        $format = InstagramCaption::forEntity($entity);

        // Should still generate a valid format
        $this->assertNotEmpty($format);
        $this->assertStringContainsString('Test Venue', $format);
    }

    /**
     * Test that additional handles with hashtags are properly included.
     *
     * @return void
     */
    public function test_instagram_format_supports_hashtags()
    {
        // Set the config value with both handles and hashtags
        config(['app.instagram_additional_handles' => '@pgh.events,#pittsburghrocks,#events']);

        $user = User::factory()->create();
        $eventType = EventType::first();
        $visibility = Visibility::first();

        $event = Event::factory()->create([
            'name' => 'Test Event',
            'slug' => 'test-event',
            'short' => 'A test event',
            'created_by' => $user->id,
            'updated_by' => $user->id,
            'event_type_id' => $eventType->id,
            'visibility_id' => $visibility->id,
        ]);

        $format = InstagramCaption::forEvent($event);

        $this->assertStringContainsString('@pgh.events', $format);
        $this->assertStringContainsString('#pittsburghrocks', $format);
        $this->assertStringContainsString('#events', $format);
    }

    public function test_an_event_caption_points_to_the_bio_link_instead_of_its_own_address(): void
    {
        $venue = Entity::factory()->create(['name' => 'Zq Caption Hall']);
        $event = Event::factory()->create(['venue_id' => $venue->id]);

        // the lines take turns by id; every one of them says where to go
        $captions = [];
        foreach (range(4, 7) as $id) {
            $event->id = $id;
            $captions[] = $caption = InstagramCaption::forEvent($event);
            $this->assertStringContainsStringIgnoringCase('link in bio', $caption);
            $this->assertStringNotContainsString('/events/'.$event->slug, $caption);
            $this->assertSame($caption, InstagramCaption::forEvent($event));
        }

        $this->assertCount(4, array_unique($captions));
        $this->assertStringContainsString('Follow Zq Caption Hall on ', implode('', $captions));
        $this->assertStringNotContainsStringIgnoringCase('link in bio', InstagramCaption::forEvent($event, callToAction: false));
    }

    public function test_a_caption_never_offers_to_follow_an_unlisted_venue(): void
    {
        $venue = Entity::factory()->create(['name' => 'Zq Hidden Hall', 'entity_status_id' => EntityStatus::UNLISTED]);
        $event = Event::factory()->create(['venue_id' => $venue->id]);

        foreach (range(4, 7) as $id) {
            $event->id = $id;
            $this->assertStringNotContainsString('Follow Zq Hidden Hall', InstagramCaption::forEvent($event));
        }
    }

    public function test_an_entity_caption_offers_to_follow_it(): void
    {
        $entity = Entity::factory()->create(['name' => 'Zq Caption Band']);

        $caption = InstagramCaption::forEntity($entity);

        $this->assertStringContainsString('Follow Zq Caption Band on ', $caption);
        $this->assertStringContainsString('link in bio', $caption);
        $this->assertStringNotContainsString('/entities/'.$entity->slug, $caption);
    }
}
