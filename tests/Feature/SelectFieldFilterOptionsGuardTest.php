<?php

namespace Tests\Feature;

use Illuminate\Events\Dispatcher;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Tests\TestCase;

/**
 * The <x-ui.select-field load="..."> control asks custom.js to fetch the rest
 * of a long filter list from the filter-options route when its dropdown opens
 * (#2593). That route was added recently, so in the short window just after a
 * deploy — before the compiled route cache is rebuilt — it is not yet
 * registered. The select renders on the events, entities and series list
 * pages, so an unguarded route('filter-options') call fataled those whole
 * pages with "Route [filter-options] not defined" (Sentry EVENTREPO-10J).
 *
 * These are pure render tests: the component only touches Route::has / route(),
 * so no database is needed.
 */
class SelectFieldFilterOptionsGuardTest extends TestCase
{
    public function test_it_renders_the_lazy_load_url_when_the_route_exists(): void
    {
        $this->assertTrue(Route::has('filter-options'));

        $html = Blade::render(
            '<x-ui.select-field name="filters[venue]" load="venues/slug" :options="[]" />'
        );

        $this->assertStringContainsString('data-options-url="'.route('filter-options', ['venues', 'slug']).'"', $html);
    }

    public function test_it_still_renders_when_the_route_cache_is_stale_and_lacks_the_route(): void
    {
        // Simulate the post-deploy window: swap in a router that has no named
        // routes, so Route::has('filter-options') is false just as a stale
        // compiled route cache would make it.
        Route::swap(new Router(new Dispatcher($this->app), $this->app));
        URL::setRoutes(Route::getRoutes());
        $this->assertFalse(Route::has('filter-options'));

        try {
            route('filter-options', ['venues', 'slug']);
            $this->fail('The stale route collection should not generate a filter-options URL.');
        } catch (RouteNotFoundException $exception) {
            $this->assertStringContainsString('filter-options', $exception->getMessage());
        }

        $html = Blade::render(
            '<x-ui.select-field name="filters[venue]" load="venues/slug" :options="[]" />'
        );

        // The page renders (no RouteNotFoundException) and simply omits the
        // lazy-load URL until the route resolves.
        $this->assertStringContainsString('<select', $html);
        $this->assertStringNotContainsString('data-options-url', $html);
    }
}
