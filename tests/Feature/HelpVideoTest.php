<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/**
 * The how-to videos (config/help_videos.php): a video shows nowhere until its
 * YouTube id is set, then as a link beside what it explains and on the help page.
 */
class HelpVideoTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withExceptionHandling();
    }

    public function test_a_video_without_an_id_renders_nothing(): void
    {
        config(['help_videos.add-event.id' => null]);

        $this->assertSame('', trim(Blade::render('<x-help-video key="add-event" />')));
        $this->assertSame('', trim(Blade::render('<x-help-video key="add-event" embed />')));
    }

    public function test_an_unknown_key_renders_nothing(): void
    {
        $this->assertSame('', trim(Blade::render('<x-help-video key="no-such-video" />')));
    }

    public function test_a_video_with_an_id_is_a_link_to_youtube(): void
    {
        config(['help_videos.add-event.id' => 'Abc123_-xyz']);

        $html = Blade::render('<x-help-video key="add-event" />');

        $this->assertStringContainsString('href="https://www.youtube.com/watch?v=Abc123_-xyz"', $html);
        $this->assertStringContainsString('Watch: Add an event from its flyer (4:00)', $html);
        $this->assertStringNotContainsString('<iframe', $html);
    }

    public function test_an_embed_loads_the_player_only_on_click(): void
    {
        config(['help_videos.overview.id' => 'Abc123_-xyz']);

        $html = Blade::render('<x-help-video key="overview" embed />');

        $this->assertStringContainsString('aria-label="Play video: Arcane City in 90 seconds"', $html);
        $this->assertStringContainsString('https://i.ytimg.com/vi/Abc123_-xyz/hqdefault.jpg', $html);
        // the iframe sits in an Alpine template, so nothing is fetched until the click
        $this->assertMatchesRegularExpression('/<template x-if="playing">\s*<iframe[^>]+youtube-nocookie\.com\/embed\/Abc123_-xyz/', $html);
        // recorded on a phone, so it is embedded portrait
        $this->assertStringContainsString('aspect-[9/16]', $html);
    }

    public function test_the_help_page_drops_the_old_videos_and_hides_the_video_list_until_one_is_up(): void
    {
        foreach (array_keys(config('help_videos')) as $key) {
            config(["help_videos.$key.id" => null]);
        }

        $html = $this->get('/help')->assertOk()->getContent();

        foreach (['RJB2VogM5tg', 'EMVDXGbwxvA', 'Qj4f2k2x3ho', 'dtqjrb1SiYw', 'TtV17-d1GNU'] as $oldVideo) {
            $this->assertStringNotContainsString($oldVideo, $html);
        }
        $this->assertStringNotContainsString('id="videos"', $html);
        $this->assertStringNotContainsString('href="#videos"', $html);
    }

    public function test_the_help_page_lists_the_videos_that_are_up(): void
    {
        config(['help_videos.overview.id' => 'Overview123', 'help_videos.series.id' => 'Series12345']);

        $this->get('/help')->assertOk()
            ->assertSee('id="videos"', false)
            ->assertSee('href="#videos"', false)
            ->assertSee('Watch: Arcane City in 90 seconds (1:30)')
            ->assertSee('Watch: Recurring nights as a series (2:30)')
            ->assertSee('Play video: Arcane City in 90 seconds')
            ->assertDontSee('Watch: Using the API');
    }

    public function test_the_add_event_page_links_its_video_once_it_is_up(): void
    {
        $user = User::factory()->create(['user_status_id' => UserStatus::ACTIVE]);

        config(['help_videos.add-event.id' => null]);
        $this->actingAs($user)->get('/events/create')->assertOk()
            ->assertDontSee('Watch: Add an event from its flyer');

        config(['help_videos.add-event.id' => 'AddEvent123']);
        $this->actingAs($user)->get('/events/create')->assertOk()
            ->assertSee('Watch: Add an event from its flyer (4:00)')
            ->assertSee('https://www.youtube.com/watch?v=AddEvent123', false);
    }
}
