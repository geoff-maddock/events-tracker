<?php

namespace Database\Factories;

use App\Models\Entity;
use App\Models\OutreachMessage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OutreachMessage>
 */
class OutreachMessageFactory extends Factory
{
    protected $model = OutreachMessage::class;

    /**
     * A sent email.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'entity_id' => fn () => Entity::factory()->create()->id,
            'channel' => OutreachMessage::CHANNEL_EMAIL,
            'address' => $this->faker->unique()->safeEmail(),
            'subject' => $this->faker->sentence(4),
            'body' => $this->faker->paragraph(),
            'status' => OutreachMessage::STATUS_SENT,
            'sent_at' => now(),
        ];
    }
}
