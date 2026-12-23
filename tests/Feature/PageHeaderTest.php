<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * Page titles (#2515): the one <h1> of a page comes from <x-page-header>, so
 * every page has the same title style and a new view can't bring its own.
 */
class PageHeaderTest extends TestCase
{
    /**
     * Views that draw their own <h1>, and why.
     */
    private const OWN_HEADING = [
        'components/page-header.blade.php' => 'the component itself',
        'partials/home-intro-tw.blade.php' => 'the landing page intro, which grows when it is opened',
        'player/show-tw.blade.php'         => 'the pop-out player, a small window with its own bar',
        'player/window-tw.blade.php'         => 'the pop-out player, a small window with its own bar',
        'wrapped/show.blade.php'           => 'Wrapped, a standalone full-screen page',
    ];

    public function test_no_view_writes_its_own_h1(): void
    {
        $offenders = [];

        foreach ((new Finder())->files()->in(resource_path('views'))->name('*.blade.php')->exclude(['emails', 'vendor', 'errors']) as $file) {
            $path = str_replace('\\', '/', $file->getRelativePathname());
            if (isset(self::OWN_HEADING[$path])) {
                continue;
            }
            if (preg_match('/<h1\b/', $file->getContents())) {
                $offenders[] = $path;
            }
        }

        // the error pages are left out above: each is a status number shown large, not a titled page
        $this->assertSame([], $offenders, 'These views write their own <h1>; use <x-page-header> instead.');
    }

    public function test_the_exemptions_still_exist(): void
    {
        foreach (array_keys(self::OWN_HEADING) as $path) {
            $this->assertFileExists(resource_path('views/'.$path), $path.' is gone: remove it from OWN_HEADING');
        }
    }

    public function test_it_draws_one_h1_with_only_the_title_in_it(): void
    {
        $html = Blade::render(<<<'BLADE'
            <x-page-header title="Artists & Venues">
                <x-slot:crumbs><a href="/tags/techno">Techno</a></x-slot:crumbs>
                Discover venues.
                <x-slot:actions><a href="/entities/create">Add</a></x-slot:actions>
            </x-page-header>
            BLADE);

        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertStringContainsString('<h1 class="inline">Artists &amp; Venues</h1>', $html);
        // the crumbs and buttons are links, and sit outside the heading
        $this->assertMatchesRegularExpression('#</h1>.*Techno.*Discover venues\..*Add#s', $html);
    }

    public function test_an_empty_header_has_no_subtitle_or_actions(): void
    {
        $html = Blade::render('<x-page-header title="Tags" />');

        $this->assertStringNotContainsString('text-muted-foreground', $html);
        // just the title's two wrappers
        $this->assertSame(2, substr_count($html, '<div'));
    }

    public function test_a_title_with_markup_is_the_title_slot(): void
    {
        $html = Blade::render('<x-page-header record><x-slot:title>Edit <span>{{ $name }}</span></x-slot:title></x-page-header>', ['name' => 'A <b>']);

        $this->assertStringContainsString('<h1 class="inline">Edit <span>A &lt;b&gt;</span></h1>', $html);
        $this->assertStringContainsString('md:text-4xl', $html);
    }
}
