<?php

namespace Database\Factories;

use App\Models\OutreachTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OutreachTemplate>
 */
class OutreachTemplateFactory extends Factory
{
    protected $model = OutreachTemplate::class;

    /**
     * An email template.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => $this->faker->unique()->words(3, true),
            'channel' => 'email',
            'subject' => 'Your page on Arcane City',
            'body' => 'Hi {{name}}, your page is {{url}}. {{sender_name}}',
            'is_follow_up' => false,
            'sort' => 0,
        ];
    }

    public function instagram(): static
    {
        return $this->state(fn () => ['channel' => 'instagram', 'subject' => null]);
    }
}
