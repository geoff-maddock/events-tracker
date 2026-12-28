<?php

namespace Tests\Feature;

use App\Models\Alias;
use App\Models\Entity;
use App\Models\EntityStatus;
use App\Models\Event;
use App\Models\SearchLog;
use App\Models\Series;
use App\Models\Tag;
use App\Models\Visibility;
use App\Services\SearchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The name that was typed comes first, whatever its punctuation, spacing or a
 * wrong letter (#2620).
 *
 * InnoDB FULLTEXT doesn't see rows created inside the test transaction (see
 * SearchVisibilityTest), so what stands in here for a page that only mentions
 * the keyword is one that is tagged with it.
 */
class SearchRankingTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function entity(string $name, array $attributes = []): Entity
    {
        return Entity::factory()->create($attributes + ['name' => $name, 'entity_status_id' => EntityStatus::ACTIVE]);
    }

    private function event(string $name, array $attributes = []): Event
    {
        return Event::factory()->create($attributes + [
            'name' => $name,
            'visibility_id' => Visibility::VISIBILITY_PUBLIC,
            'start_at' => now()->subYear(),
            'series_id' => null,
            'venue_id' => null,
            'promoter_id' => null,
        ]);
    }

    private function series(string $name, array $attributes = []): Series
    {
        return Series::factory()->create($attributes + [
            'name' => $name,
            'visibility_id' => Visibility::VISIBILITY_PUBLIC,
            'start_at' => now()->subYear(),
        ]);
    }

    /**
     * @return list<string>
     */
    private function page(string $section, string $keyword): array
    {
        return collect(app(SearchService::class)->all($keyword, null)[$section]->items())->pluck('name')->all();
    }

    /**
     * @return list<string>
     */
    private function box(string $section, string $keyword): array
    {
        return array_column(app(SearchService::class)->lite($keyword, null)['results'][$section], 'name');
    }

    #[Test]
    public function entities_are_ordered_by_how_well_the_name_matches(): void
    {
        $tag = Tag::factory()->create(['name' => 'Qzbox']);
        $this->entity('Aaa Mention')->tags()->attach($tag);
        $this->entity('Friends of Qzbox');
        $this->entity('Qzbox Annex');
        $this->entity('Bbb Nickname')->aliases()->attach(Alias::create(['name' => 'qz-box']));
        $this->entity('Qzbox');

        $names = ['Qzbox', 'Bbb Nickname', 'Qzbox Annex', 'Friends of Qzbox'];

        $this->assertSame([...$names, 'Aaa Mention'], $this->page('entities', 'qzbox'));
        // the search box doesn't look at the tags of an artist or venue
        $this->assertSame($names, $this->box('entities', 'qzbox'));
    }

    #[Test]
    public function series_are_ordered_by_how_well_the_name_matches(): void
    {
        // the soonest first would be the other way round
        $this->series('Night at Qzbox', ['start_at' => now()->addDay()]);
        $this->series('Qzbox Sundays', ['start_at' => now()->addWeek()]);
        $this->series('Qzbox');

        $names = ['Qzbox', 'Qzbox Sundays', 'Night at Qzbox'];

        $this->assertSame($names, $this->page('series', 'qzbox'));
        $this->assertSame($names, $this->box('series', 'qzbox'));
    }

    #[Test]
    public function upcoming_events_stay_first_on_the_search_page(): void
    {
        $this->event('Night at Qzbox', ['start_at' => now()->addDay()]);
        $this->event('Qzbox Party', ['start_at' => now()->addWeek()]);
        $this->event('Last Night at Qzbox', ['start_at' => now()->subYear()]);
        $this->event('Qzbox', ['start_at' => now()->subYears(2)]);

        $this->assertSame(['Qzbox Party', 'Night at Qzbox', 'Qzbox', 'Last Night at Qzbox'], $this->page('events', 'qzbox'));
        $this->assertSame(['Qzbox', 'Qzbox Party', 'Night at Qzbox', 'Last Night at Qzbox'], $this->box('events', 'qzbox'));
    }

    #[Test]
    public function the_name_outranks_the_text_score(): void
    {
        DB::enableQueryLog();
        app(SearchService::class)->lite('qzbox', null);
        $queries = collect(DB::getQueryLog())->pluck('query');

        foreach (['events', 'entities', 'series'] as $table) {
            $sql = $queries->first(fn ($q) => str_contains($q, "from `$table`") && str_contains($q, 'order by'));
            $orderBy = substr((string) $sql, (int) strrpos((string) $sql, 'order by'));
            $this->assertMatchesRegularExpression('/CASE WHEN .*MATCH\(/s', $orderBy);

            // and the FULLTEXT match is a part of its own, not one side of an OR (#2393)
            $ids = $queries->first(fn ($q) => str_contains($q, "MATCH($table.name") && str_contains($q, 'union'));
            $this->assertNotNull($ids);
            $this->assertStringNotContainsString('BOOLEAN MODE) or', $ids);
        }
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function spellings(): array
    {
        return [
            'punctuation typed' => ["mr. qzall's", 'Mr. Qzalls Cafe'],
            'punctuation left out' => ['mr qzalls', "Mr. Qzall's Cafe"],
            'a space typed' => ['bottle qzrocket', 'Bottleqzrocket Social Hall'],
            'a space left out' => ['bottleqzrocket', 'Bottle Qzrocket'],
            'a missing letter' => ['brilqzbox', 'Brillqzbox'],
            'a missing letter in a short name' => ['qzativo', 'Qzattivo'],
            'a missing letter in one of two words' => ['qzverment center', 'Qzvernment Center'],
            'a wrong letter in the first word only' => ['bottleqzrocked', 'Bottleqzrocket Social Hall'],
            'accents and a missing letter' => ['cafe qzlise', 'Café Qzélisé'],
        ];
    }

    #[Test]
    #[DataProvider('spellings')]
    public function a_name_is_found_however_it_is_spelled(string $typed, string $name): void
    {
        $this->entity($name);
        $this->entity('Something Else');

        $this->assertSame([$name], $this->page('entities', $typed));
        $this->assertSame([$name], $this->box('entities', $typed));
    }

    #[Test]
    public function a_search_of_two_letters_finds_names(): void
    {
        $this->entity('D.Q. Zed');
        $this->entity('Radqio');

        $this->assertSame(['D.Q. Zed', 'Radqio'], $this->page('entities', 'dq'));
    }

    #[Test]
    public function a_corrected_search_says_so_and_finds_the_events_too(): void
    {
        $venue = $this->entity('Brillqzbox');
        $this->event('Some Dance Party', ['venue_id' => $venue->id]);

        $this->get('/search?keyword=brilqzbox')
            ->assertOk()
            ->assertSee('Nothing found for')
            ->assertSee('Some Dance Party');
        $this->get('/search?keyword=brillqzbox')->assertOk()->assertDontSee('Nothing found for');

        $this->getJson('/api/search?q=brilqzbox')->assertOk()
            ->assertJsonPath('query', 'brilqzbox')
            ->assertJsonPath('spelling', 'Brillqzbox')
            ->assertJsonPath('results.entities.0.name', 'Brillqzbox');
        $this->getJson('/api/search?q=brillqzbox')->assertOk()->assertJsonPath('spelling', null);

        // what was typed is what is logged
        $this->assertTrue(SearchLog::where('query', 'brilqzbox')->exists());
    }

    #[Test]
    public function a_search_that_is_close_to_nothing_finds_nothing(): void
    {
        $this->entity('Brillqzbox');
        $this->entity('Qzim');

        // too different, and too short to correct
        foreach (['brixxzbox', 'qzom'] as $typed) {
            $result = app(SearchService::class)->lite($typed, null);
            $this->assertNull($result['spelling']);
            $this->assertSame([], $result['results']['entities']);
        }
    }

    #[Test]
    public function a_correction_never_names_what_the_visitor_may_not_see(): void
    {
        $unlisted = $this->entity('Brillqzbox', ['entity_status_id' => EntityStatus::UNLISTED]);
        $unlisted->aliases()->attach(Alias::create(['name' => 'Hiddqzname']));
        $this->series('Privqzseries', ['visibility_id' => Visibility::VISIBILITY_PRIVATE]);
        $this->event('Secrqzevent', ['visibility_id' => Visibility::VISIBILITY_PRIVATE]);

        foreach (['brilqzbox', 'brillqzbox', 'hidqzname', 'hiddqzname', 'privqzserie', 'privqzseries', 'secrqz event'] as $typed) {
            $result = app(SearchService::class)->lite($typed, null);
            $this->assertNull($result['spelling'], $typed);
            $this->assertSame([], array_filter($result['results']), $typed);
        }
    }

    #[Test]
    public function odd_input_is_not_an_error(): void
    {
        $this->entity('!!!');

        $this->assertSame(['!!!'], $this->box('entities', '!!!'));
        foreach (['a-(b', '+-', '100% (live)', '\\', "o'", str_repeat('long ', 60)] as $typed) {
            $this->get('/search?'.http_build_query(['keyword' => $typed]))->assertOk();
        }
    }
}
