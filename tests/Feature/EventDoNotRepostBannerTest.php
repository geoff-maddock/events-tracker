<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Visibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * An event marked "Do not repost on socials" says so on its page.
 */
class EventDoNotRepostBannerTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    /** @return array<string, array{bool}> */
    public static function flags(): array
    {
        return ['marked' => [true], 'not marked' => [false]];
    }

    #[DataProvider('flags')]
    public function test_the_event_page_shows_the_banner_only_when_marked(bool $flag): void
    {
        $event = Event::factory()->create([
            'visibility_id' => Visibility::VISIBILITY_PUBLIC,
            'do_not_repost' => $flag,
        ]);

        $response = $this->get('/events/'.$event->slug)->assertOk();

        if ($flag) {
            $response->assertSee('data-do-not-repost', false)->assertSee('Do not repost on socials');
        } else {
            $response->assertDontSee('data-do-not-repost', false)->assertDontSee('Do not repost on socials');
        }
    }
}
