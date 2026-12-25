<?php

namespace Database\Factories;

use App\Models\Entity;
use App\Models\EntityStatus;
use App\Models\EntityType;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Entity>
 */
class EntityFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var string
     */
    protected $model = Entity::class;

    /**
     * Define the model's default state.
     *
     * @return array
     */
    public function definition()
    {
        return [
            'name' => $this->faker->name,
            // slugs are unique, and two faker names can be the same
            'slug' => Str::slug($this->faker->name).'-'.Str::lower(Str::random(6)),
            'short' => $this->faker->text(100),
            'description' => $this->faker->text(254),
            'entity_type_id' => function () {
                return EntityType::all()->random()->id;
            },
            // unlisted entities are hidden from everyone but admins, so a test that
            // wants one sets entity_status_id itself
            'entity_status_id' => function () {
                return EntityStatus::where('id', '!=', EntityStatus::UNLISTED)->get()->random()->id;
            },
            'facebook_username' => $this->faker->name,
            'twitter_username' => $this->faker->name,
            'instagram_username' => Str::lower(Str::random(12)),
            'created_by' => 1
        ];
    }

    /**
     * Indicate that the entity type is venue.
     *
     * @return \Illuminate\Database\Eloquent\Factories\Factory
     */
    public function venue()
    {
        return $this->state(function (array $attributes) {
            return [
                'entity_type_id' => EntityType::SPACE
            ];
        });
    }

    /**
     * Indicate that the entity type is promoter.
     *
     * @return \Illuminate\Database\Eloquent\Factories\Factory
     */
    public function promoter()
    {
        // TODO this might not be correct
        return $this->state(function (array $attributes) {
            return [
                'entity_type_id' => EntityType::INDIVIDUAL
            ];
        });
    }
}
