<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\EntityStatus;
use App\Models\EntityType;
use App\Models\Profile;
use App\Models\Role;
use App\Models\Series;
use App\Models\User;
use App\Models\UserStatus;
use App\Rules\InstagramHandle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Instagram handles are saved bare, whichever form or API they come through,
 * and a value with no handle in it is refused (#2600).
 */
class InstagramHandleWritesTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withExceptionHandling();
        $this->owner = User::factory()->create(['user_status_id' => UserStatus::ACTIVE]);
    }

    /**
     * @return array<string, mixed>
     */
    private function entityForm(string $slug, ?string $instagram): array
    {
        return [
            'name' => 'ZZ Handle Entity',
            'slug' => $slug,
            'short' => 'A short ZZ',
            'description' => 'A long ZZ description',
            'entity_type_id' => EntityType::query()->value('id'),
            'entity_status_id' => EntityStatus::query()->value('id'),
            'instagram_username' => $instagram,
            'role_list' => [Role::query()->value('id')],
        ];
    }

    public function test_the_entity_form_saves_a_pasted_profile_address_as_the_handle(): void
    {
        $this->actingAs($this->owner)
            ->post('/entities', $this->entityForm('zz-handle-entity', 'https://www.instagram.com/zz.handle_/'))
            ->assertSessionHasNoErrors();

        $entity = Entity::where('slug', 'zz-handle-entity')->sole();
        $this->assertSame('zz.handle_', $entity->instagram_username);

        $this->actingAs($this->owner)
            ->put("/entities/{$entity->slug}", $this->entityForm('zz-handle-entity', '@zzrenamed'))
            ->assertSessionHasNoErrors();
        $this->assertSame('zzrenamed', $entity->fresh()->instagram_username);
    }

    public function test_the_entity_form_refuses_a_value_that_is_not_a_handle(): void
    {
        $entity = Entity::factory()->create(['slug' => 'zz-handle-entity', 'created_by' => $this->owner->id, 'instagram_username' => 'zzkept']);

        $this->actingAs($this->owner)
            ->put("/entities/{$entity->slug}", $this->entityForm('zz-handle-entity', '412 Main St, Pittsburgh'))
            ->assertSessionHasErrors(['instagram_username' => InstagramHandle::MESSAGE]);
        $this->assertSame('zzkept', $entity->fresh()->instagram_username);
    }

    public function test_a_blank_handle_is_saved_as_null(): void
    {
        $entity = Entity::factory()->create(['slug' => 'zz-handle-entity', 'created_by' => $this->owner->id, 'instagram_username' => 'zzkept']);

        $this->actingAs($this->owner)
            ->put("/entities/{$entity->slug}", $this->entityForm('zz-handle-entity', '@'))
            ->assertSessionHasNoErrors();
        $this->assertNull($entity->fresh()->instagram_username);
    }

    public function test_the_entity_api_cleans_and_validates_the_handle(): void
    {
        $entity = Entity::factory()->create(['slug' => 'zz-handle-entity', 'created_by' => $this->owner->id]);

        $this->actingAs($this->owner, 'sanctum')
            ->patchJson("/api/entities/{$entity->slug}", ['instagram_username' => 'instagram.com/zzpatched?igsh=x'])
            ->assertOk();
        $this->assertSame('zzpatched', $entity->fresh()->instagram_username);

        $this->actingAs($this->owner, 'sanctum')
            ->patchJson("/api/entities/{$entity->slug}", ['instagram_username' => 'not a handle'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('instagram_username');
        $this->assertSame('zzpatched', $entity->fresh()->instagram_username);
    }

    public function test_the_series_api_cleans_and_validates_the_handle(): void
    {
        $series = Series::factory()->create(['created_by' => $this->owner->id]);

        $this->actingAs($this->owner, 'sanctum')
            ->patchJson('/api/series/'.$series->id, ['instagram_username' => '＠zzseries'])
            ->assertOk();
        $this->assertSame('zzseries', $series->fresh()->instagram_username);

        $this->actingAs($this->owner, 'sanctum')
            ->patchJson('/api/series/'.$series->id, ['instagram_username' => 'two words'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('instagram_username');
    }

    public function test_the_profile_form_and_api_clean_the_handle(): void
    {
        $this->actingAs($this->owner)->put("/users/{$this->owner->slug}", [
            'name' => 'ZZ Handle Person',
            'email' => $this->owner->email,
            'instagram_username' => 'https://instagram.com/zzprofile/',
        ])->assertSessionHasNoErrors();
        $this->assertSame('zzprofile', Profile::where('user_id', $this->owner->id)->value('instagram_username'));

        $this->actingAs($this->owner, 'sanctum')
            ->patchJson("/api/users/{$this->owner->id}", ['profile' => ['instagram_username' => '@zzapi']])
            ->assertOk();
        $this->assertSame('zzapi', Profile::where('user_id', $this->owner->id)->value('instagram_username'));

        $this->actingAs($this->owner, 'sanctum')
            ->patchJson("/api/users/{$this->owner->id}", ['profile' => ['instagram_username' => 'no such handle!']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('profile.instagram_username');
    }
}
