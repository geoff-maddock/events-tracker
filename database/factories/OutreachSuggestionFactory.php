<?php

namespace Database\Factories;

use App\Models\Entity;
use App\Models\OutreachSuggestion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OutreachSuggestion>
 */
class OutreachSuggestionFactory extends Factory
{
    protected $model = OutreachSuggestion::class;

    /**
     * A pending suggestion found as a mailto: link.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'entity_id' => fn () => Entity::factory()->create()->id,
            'email' => strtolower($this->faker->unique()->safeEmail()),
            'source_url' => 'https://'.$this->faker->domainName().'/contact',
            'found_via' => 'mailto',
            'snippet' => $this->faker->sentence(),
            'status' => OutreachSuggestion::STATUS_PENDING,
            'rejected_everywhere' => false,
        ];
    }
}
