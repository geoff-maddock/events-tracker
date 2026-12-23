<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The trial pages of a player that survives page changes (#2607).
 */
class PlayerTrialTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withExceptionHandling();
    }

    public function test_the_trial_is_off_by_default(): void
    {
        $this->get('/player-trial')->assertNotFound();
        $this->post('/player-trial/1')->assertNotFound();
    }

    public function test_its_pages_show_when_it_is_on(): void
    {
        config(['player.trial' => true]);

        $this->get('/player-trial')
            ->assertOk()
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertSee('data-queue-url="'.route('player.queue').'"', false)
            ->assertSee('data-page="1"', false);

        $this->get('/player-trial/4')->assertOk()->assertSee('data-page="4"', false);
        $this->get('/player-trial/5')->assertNotFound();
        $this->get('/player-trial/x')->assertNotFound();
    }

    public function test_saving_redirects_to_the_next_page(): void
    {
        config(['player.trial' => true]);

        $this->post('/player-trial/1')->assertRedirect(route('player.trial', ['page' => 2]));
        $this->post('/player-trial/4')->assertRedirect(route('player.trial', ['page' => 1]));
    }
}
