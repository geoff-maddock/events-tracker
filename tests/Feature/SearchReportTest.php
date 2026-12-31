<?php

namespace Tests\Feature;

use App\Models\SearchLog;
use App\Models\User;
use App\Services\SearchReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The admin page of searches, and the pruning of old records (#2624).
 */
class SearchReportTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private const BROWSER = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) Safari/605.1.15';

    private function search(string $words, int $results = 0, string $ip = '203.0.113.1', int $daysAgo = 1, array $more = []): SearchLog
    {
        $log = new SearchLog([
            'query' => $words, 'results_count' => $results, 'source' => 'web', 'ip_address' => $ip, 'user_agent' => self::BROWSER, ...$more,
        ]);
        $log->created_at = now()->subDays($daysAgo);
        $log->save();

        return $log;
    }

    #[Test]
    public function searches_that_differ_in_case_or_spacing_are_one(): void
    {
        $this->search('Bottle Rocket');
        $this->search(' bottle  rocket', ip: '203.0.113.2');
        $this->search('bottlerocket', ip: '203.0.113.2');
        $this->search('something else', 4);

        $top = app(SearchReport::class)->top(30);

        $this->assertCount(2, $top);
        $this->assertSame('bottlerocket', strtolower(str_replace(' ', '', $top[0]->words)));
        $this->assertSame([2, 3], [$top[0]->visitors, $top[0]->searches]);
        $this->assertCount(1, app(SearchReport::class)->top(30, foundNothing: true));
    }

    #[Test]
    public function many_visitors_come_before_one_who_repeats_a_search(): void
    {
        foreach (range(1, 5) as $ignored) {
            $this->search('again and again');
        }
        $this->search('wanted by two', ip: '203.0.113.2');
        $this->search('wanted by two', ip: '203.0.113.3');

        $this->assertSame(['wanted by two', 'again and again'], app(SearchReport::class)->top(30)->pluck('words')->all());
    }

    #[Test]
    public function partial_words_crawlers_and_older_searches_are_left_out(): void
    {
        $this->search('counted');
        $this->search('typed so f', more: ['source' => 'api']);
        $this->search('crawled', more: ['user_agent' => 'Mozilla/5.0 (compatible; Googlebot/2.1)']);
        $this->search('scripted', more: ['user_agent' => null]);
        $this->search('earlier', daysAgo: 40);

        $report = app(SearchReport::class);
        $this->assertSame(['counted'], $report->top(30)->pluck('words')->all());
        $this->assertSame(['searches' => 1, 'nothing' => 1, 'bots' => 2], $report->totals(30));
        $this->assertCount(2, $report->top(90));
    }

    #[Test]
    public function the_page_is_for_admins_and_names_nobody(): void
    {
        $searcher = User::factory()->create(['name' => 'Quentin Searcher']);
        $this->search('lost venue', more: ['user_id' => $searcher->id]);
        $this->search('months ago', daysAgo: 60);

        $this->withExceptionHandling();
        $this->get('/admin/searches')->assertRedirect('/login');
        $this->actingAs(User::factory()->create())->get('/admin/searches')->assertForbidden();

        $user = User::factory()->create();
        $user->assignGroup('admin');
        $admin = $this->actingAs($user);
        $admin->get('/admin/searches')->assertOk()
            ->assertSee('lost venue')->assertDontSee('months ago')
            ->assertDontSee('203.0.113.1')->assertDontSee('Quentin Searcher');
        $admin->get('/admin/searches?days=90')->assertOk()->assertSee('months ago');
        $admin->get('/admin/searches?days=nonsense')->assertOk()->assertDontSee('months ago');
    }

    #[Test]
    public function records_older_than_a_year_are_deleted(): void
    {
        $old = $this->search('old', daysAgo: SearchLog::RETENTION_DAYS + 1);
        $kept = $this->search('kept', daysAgo: SearchLog::RETENTION_DAYS - 1);

        $this->artisan('searches:prune --dry-run')->expectsOutputToContain('Would remove 1')->assertSuccessful();
        $this->assertModelExists($old);

        $this->artisan('searches:prune')->expectsOutputToContain('Removed 1')->assertSuccessful();
        $this->assertModelMissing($old);
        $this->assertModelExists($kept);

        $this->artisan('schedule:list')->expectsOutputToContain('searches:prune');
    }
}
