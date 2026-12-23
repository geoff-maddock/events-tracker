<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\PageVisits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Page changes without a full reload (#2607, phase 1).
 */
class PageVisitsTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_pages_load_as_usual_while_it_is_off(): void
    {
        config(['page_visits.enabled' => false]);

        $this->get('/events')->assertOk()
            ->assertDontSee('name="page-visits"', false)
            ->assertDontSee('turbo-visit-control', false)
            ->assertDontSee('data-turbo-track', false);
    }

    public function test_a_covered_page_turns_it_on_and_another_page_asks_for_a_full_load(): void
    {
        config(['page_visits.enabled' => true]);

        $this->get('/events')->assertOk()
            ->assertSee('<meta name="page-visits" content="'.e(PageVisits::pattern()).'">', false)
            ->assertDontSee('turbo-visit-control', false);

        $this->get('/login')->assertOk()
            ->assertDontSee('name="page-visits"', false)
            ->assertSee('<meta name="turbo-visit-control" content="reload">', false);
    }

    #[DataProvider('paths')]
    public function test_which_paths_are_covered(string $path, bool $covered): void
    {
        config(['page_visits.enabled' => true]);

        $this->assertSame($covered, PageVisits::covers($path));
    }

    /** @return array<string, array{string, bool}> */
    public static function paths(): array
    {
        return [
            'home' => ['/', true],
            'a list' => ['events', true],
            'an event' => ['events/some-show', true],
            'an event named like a form' => ['events/create-your-own-night', true],
            'a date, several parts' => ['events/by-date/2026/12/23', true],
            'a venue by its role' => ['venue/some-place', true],
            'calendar by tag' => ['calendar/tag/techno', true],
            'the create form' => ['events/create', false],
            'an edit form' => ['events/some-show/edit', false],
            'a calendar file' => ['events/some-show/ical', false],
            'an export' => ['events/export', false],
            'Wrapped, a page with its own layout' => ['tags/techno/wrapped/2026', false],
            'login' => ['login', false],
            'admin' => ['admin/outreach', false],
        ];
    }

    public function test_a_page_change_that_ends_on_another_page_keeps_the_message_for_the_full_load(): void
    {
        config(['page_visits.enabled' => true]);

        $this->withSession(['flash_message' => ['title' => 'Hello', 'message' => 'Kept for the real load', 'level' => 'info'], '_flash' => ['new' => ['flash_message'], 'old' => []]]);

        $this->get('/login', [PageVisits::HEADER => '1'])->assertOk()
            ->assertSee('turbo-visit-control', false)
            ->assertDontSee('Kept for the real load');

        $this->flushHeaders()->get('/login')->assertOk()->assertSee('Kept for the real load');
    }

    public function test_a_covered_page_is_answered_in_full(): void
    {
        config(['page_visits.enabled' => true]);

        $this->get('/events', [PageVisits::HEADER => '1'])->assertOk()->assertSee('id="main-content"', false);
    }

    public function test_the_layouts_scripts_run_once_for_all_the_pages_that_follow(): void
    {
        $layout = (string) file_get_contents(resource_path('views/layouts/app-tw.blade.php'));
        preg_match_all('/<script[^>]*\ssrc=[^>]*/', $layout, $scripts);

        $this->assertNotEmpty($scripts[0]);

        foreach ($scripts[0] as $script) {
            $this->assertStringContainsString('data-turbo-eval="false"', $script);
        }
    }
}
