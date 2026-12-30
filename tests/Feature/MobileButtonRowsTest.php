<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\Follow;
use App\Models\User;
use App\Models\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The buttons over a list are one word each on a phone, so they stay on one
 * row, and keep their full label for wider screens and screen readers.
 */
class MobileButtonRowsTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_the_buttons_over_a_list_have_a_short_and_a_full_label(): void
    {
        $this->actingAs($this->admin())->get('/events')->assertOk()
            ->assertSee($this->shortLabel('Add', 'Add Event'), false)
            ->assertSee($this->shortLabel('Poster', 'Poster of this list'), false);
        $this->get('/entities')->assertOk()->assertSee($this->shortLabel('Add', 'Add Artist or Venue'), false);
        $this->get('/series')->assertOk()->assertSee($this->shortLabel('Add', 'Add Series'), false);
    }

    public function test_the_radar_lists_play_and_poster_last_with_their_full_labels(): void
    {
        $admin = $this->admin();
        Follow::create(['user_id' => $admin->id, 'object_type' => 'entity', 'object_id' => Entity::factory()->create()->id]);

        $this->actingAs($admin)->get('/radar')->assertOk()
            ->assertSeeInOrder(['<span>Recent Events</span>', '<span>All Events</span>', '>Play my radar</span>', '<span>Poster of what I follow</span>'], false);
    }

    private function admin(): User
    {
        $admin = User::factory()->create(['user_status_id' => UserStatus::ACTIVE]);
        $admin->assignGroup('admin');

        return $admin;
    }

    private function shortLabel(string $short, string $full): string
    {
        return '<span class="sm:hidden" aria-hidden="true">'.$short.'</span><span class="max-sm:sr-only">'.$full.'</span>';
    }
}
