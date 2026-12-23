<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\Link;
use App\Services\Embeds\OembedExtractor;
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
        $this->get('/player-trial/bandcamp')->assertNotFound();
    }

    public function test_bandcamp_releases_come_from_album_and_track_links_only(): void
    {
        config(['player.trial' => true]);
        Link::query()->delete();

        $entity = Entity::factory()->create(['name' => 'Release Act']);
        foreach (['https://act.bandcamp.com/', 'https://act.bandcamp.com/album/one', 'https://act.bandcamp.com/track/gone'] as $url) {
            $entity->links()->attach(Link::create(['text' => 'Bandcamp', 'url' => $url]));
        }

        $this->mock(OembedExtractor::class)
            ->shouldReceive('getSourcesForUrl')->twice()
            ->andReturnUsing(fn (string $url) => str_ends_with($url, '/one')
                ? [['provider' => 'bandcamp', 'url' => $url, 'src' => 'https://bandcamp.com/EmbeddedPlayer/album=1/', 'title' => 'One']]
                : []);

        $this->getJson('/player-trial/bandcamp')
            ->assertOk()
            ->assertJsonPath('links', 2)
            ->assertJsonPath('readable', 1)
            ->assertJsonCount(1, 'sources')
            ->assertJsonPath('sources.0.artist', 'Release Act')
            ->assertJsonPath('sources.0.title', 'One');
    }

    public function test_a_set_album_plays_when_no_link_is_readable(): void
    {
        config(['player.trial' => true]);
        Link::query()->delete();

        $this->getJson('/player-trial/bandcamp')
            ->assertOk()
            ->assertJsonPath('links', 0)
            ->assertJsonPath('readable', 0)
            ->assertJsonCount(1, 'sources');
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
