<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\Entity;
use App\Models\Photo;
use App\Models\User;
use App\Models\UserStatus;
use App\Rules\InstagramHandle;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\WithoutMiddleware;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;

class EntitiesTest extends TestCase
{
    // refresh database and run migrations before test
    use RefreshDatabase;

    // reseed the database
    protected $seed = true;

    private $entity;

    public function setUp():void
    {
        parent::setUp();

        $this->entity = Entity::factory()->create();
    }

    /**
     * Test that entities are browsable
     */
    #[Test]
    public function entities_browsable()
    {
        $this->get('/entities')->assertSee('Artists & Venues');
    }

    #[Test]
    public function a_user_can_view_a_single_entity()
    {
        // create an entity
        $entity = Entity::factory()->create();

        // when we visit an entity page
        $this->get('/entities/' . $entity->slug)
            ->assertSee($entity->name);

        // show failing for some unknown reason
    }

    #[Test]
    public function a_user_can_edit_an_entity_they_own()
    {
        // create a user
	$user = User::factory()->create(['email_verified_at' => Carbon::now(), 'user_status_id' => UserStatus::ACTIVE]);

        // add an entity created by that user
        $entity = Entity::factory()
            ->create(['created_by' => $user->id, 'slug' => 'my-entity']);

        // try to edit the entity as the user who created
        $this->actingAs($user)
            ->get('/entities/' . $entity->slug . '/edit')
            ->assertStatus(200)
            ->assertSee($entity->name);
    }

    #[Test]
    public function an_entity_has_a_creator()
    {
        // add that thread
        $entity = Entity::factory()->make();

        $this->assertInstanceOf(User::class, $entity->user);
    }

    #[Test]
    public function an_entity_can_add_a_photo()
    {
        // create a photo
        $photo = Photo::factory()->create();

        $this->entity->addPhoto($photo);

        $one = $this->entity->photos->first();

        $this->assertInstanceOf(Photo::class, $one);
    }

    #[Test]
    public function an_entity_page_excludes_related_event_photos_by_default()
    {
        $entity = Entity::factory()->create(['slug' => 'gallery-entity']);

        $directPhoto = Photo::factory()->create([
            'name' => 'direct-photo',
            'path' => 'photos/direct-photo.jpg',
            'thumbnail' => 'photos/tn-direct-photo.jpg',
            'is_primary' => 1,
        ]);

        $eventPhoto = Photo::factory()->create([
            'name' => 'event-photo',
            'path' => 'photos/event-photo.jpg',
            'thumbnail' => 'photos/tn-event-photo.jpg',
            'is_primary' => 0,
        ]);

        $entity->addPhoto($directPhoto);

        $event = \App\Models\Event::factory()->create([
            'start_at' => now()->subDay(),
            'end_at' => now(),
        ]);
        $event->entities()->attach($entity->id);
        $event->addPhoto($eventPhoto);

        $this->assertCount(1, $entity->fresh()->getGalleryPhotos());
        $this->assertCount(2, $entity->fresh()->getGalleryPhotos(24, true));

        $this->get('/entities/' . $entity->slug)
            ->assertOk()
            ->assertSee('tn-direct-photo.jpg')
            ->assertDontSee('tn-event-photo.jpg');
    }

    #[Test]
    public function an_authenticated_user_can_create_new_entities()
    {
        $this->signIn();

        $entity = Entity::factory()->make();
        $entity->slug = 'new-entity';

        $this->assertMatchesRegularExpression(InstagramHandle::PATTERN, $entity->instagram_username);

        $response = $this->post('/entities', $entity->toArray());

        $this->get($response->headers->get('Location'))
           ->assertSee($entity->name);
    }

//    /** @test */
//    function a_user_can_filter_entities_according_to_a_tag()
//    {
//        $tag = create('App\Models\Tag');
//        $entityWithTag = create('App\Thread', ['thread_category_id' => $category->id]);
//        $threadNotInCategory = create('App\Thread');
//
//        $this->get('/threads/category/' . $category->name)
//            ->assertSee($threadInCategory->name)
//            ->assertDontSee($threadNotInCategory->name);
//    }
//
//    /** @test */
//    function a_user_can_filter_threads_by_any_username()
//    {
//        $this->signIn(create(User::class, ['name' => 'JohnDoe']));
//
//        $threadByJohn = create('App\Thread', ['created_by' => auth()->id()]);
//        $threadNotByJohn = create('App\Thread', ['created_by' => 1]);
//        $threadNotByJohn->created_by = 1;
//        $threadNotByJohn->save();
//
//        $this->get('threads/filter?filter_user=JohnDoe')
//            ->assertSee($threadByJohn->name)
//            ->assertDontSee($threadNotByJohn->name);
//    }
}
