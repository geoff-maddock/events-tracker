<?php

namespace Tests\Feature;

use App\Models\AudioSource;
use App\Models\Entity;
use App\Models\Event;
use App\Models\Link;
use App\Services\Embeds\OembedExtractor;
use App\Services\Embeds\Provider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Sleep;
use Tests\TestCase;

/**
 * What Bandcamp links can play is kept in the database, so that playing one asks
 * Bandcamp nothing, and a refusal never loses what was found before (#1645).
 */
class AudioSourcesTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private const ARTIST = 'https://artist.bandcamp.com/';

    private const ALBUM = 'https://artist.bandcamp.com/album/one';

    private BandcampDouble $bandcamp;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Sleep::fake();
        $this->bandcamp = new BandcampDouble();
        $this->app->instance(Provider::class, $this->bandcamp);
    }

    private function release(int $id): string
    {
        return '<meta property="og:title" content="Album '.$id.'"><meta property="og:video" content="https://bandcamp.com/EmbeddedPlayer/v=2/album='.$id.'/">';
    }

    private function artistPlays(int ...$ids): void
    {
        $this->bandcamp->pages[self::ARTIST.'music'] = implode('', array_map(fn (int $id) => '<a href="/album/'.$id.'">x</a>', $ids));

        foreach ($ids as $id) {
            $this->bandcamp->pages[self::ARTIST.'album/'.$id] = $this->release($id);
        }
    }

    /**
     * @phpstan-impure
     *
     * @return list<string>
     */
    private function titles(string $url = self::ARTIST): array
    {
        return array_column($this->app->make(OembedExtractor::class)->getSourcesForUrl($url), 'title');
    }

    private function due(string $url = self::ARTIST): void
    {
        AudioSource::where('url_hash', AudioSource::hashFor($url))->update(['next_check_at' => now()->subMinute()]);
    }

    private function artistWith(string $url): Entity
    {
        $entity = Entity::factory()->create();
        $entity->links()->save(new Link(['url' => $url, 'text' => 'Bandcamp']));

        return $entity;
    }

    public function test_an_artist_page_is_read_from_its_music_page_and_never_its_bare_address(): void
    {
        $this->artistPlays(1, 2);

        $this->assertSame(['Album 1', 'Album 2'], $this->titles());
        $this->assertSame([self::ARTIST.'music', self::ARTIST.'album/1', self::ARTIST.'album/2'], $this->bandcamp->fetched);
    }

    public function test_a_saved_link_is_played_without_asking_bandcamp_even_after_the_cache_is_cleared(): void
    {
        $this->artistPlays(1);
        $this->titles();
        $this->bandcamp->fetched = [];
        Cache::flush();

        $this->assertSame(['Album 1'], $this->titles());
        // the same page, written another way
        $this->assertSame(['Album 1'], $this->titles('http://Artist.bandcamp.com'));
        $this->assertSame([], $this->bandcamp->fetched);
    }

    public function test_opening_a_page_with_an_unsaved_link_saves_it(): void
    {
        $this->artistPlays(1);
        $artist = $this->artistWith(self::ARTIST);

        $this->getJson('/entities/'.$artist->slug.'/embeds')->assertOk()->assertJsonCount(1, 'data');

        $this->assertSame(AudioSource::STATUS_OK, AudioSource::sole()->status);
    }

    public function test_a_refusal_keeps_what_was_found_before(): void
    {
        $this->artistPlays(1);
        $this->titles();
        $this->bandcamp->statuses[self::ARTIST.'music'] = 403;
        $this->due();

        $this->artisan('audio:refresh')->assertSuccessful();

        $row = AudioSource::sole();
        $this->assertSame([AudioSource::STATUS_REFUSED, 403, 1], [$row->status, $row->http_status, $row->failures]);
        $this->assertTrue($row->next_check_at?->isFuture());
        $this->assertSame(['Album 1'], $this->titles());
    }

    public function test_a_lookup_cut_short_does_not_replace_a_fuller_one(): void
    {
        $this->artistPlays(1, 2, 3);
        $this->titles();
        $this->bandcamp->statuses[self::ARTIST.'album/2'] = 500;
        $this->bandcamp->statuses[self::ARTIST.'album/3'] = 500;

        $this->app->make(OembedExtractor::class)->refresh(self::ARTIST);

        $this->assertCount(3, $this->titles());
    }

    public function test_a_page_that_is_gone_is_cleared_and_a_release_that_is_gone_is_dropped(): void
    {
        $this->artistPlays(1, 2);
        $this->titles();
        $extractor = $this->app->make(OembedExtractor::class);

        $this->bandcamp->statuses[self::ARTIST.'album/2'] = 404;
        $extractor->refresh(self::ARTIST);
        $this->assertSame(['Album 1'], $this->titles());

        $this->bandcamp->statuses[self::ARTIST.'music'] = 404;
        $extractor->refresh(self::ARTIST);
        $this->assertSame([], $this->titles());
    }

    public function test_too_many_requests_stops_every_lookup_for_a_while(): void
    {
        $this->bandcamp->statuses[self::ALBUM] = 429;
        $this->bandcamp->after = 1800;
        $this->titles(self::ALBUM);
        $this->bandcamp->fetched = [];
        $this->artistPlays(1);
        $this->artistWith(self::ARTIST);

        $this->assertSame([], $this->titles());
        $this->artisan('audio:refresh')->assertSuccessful();
        $this->assertSame([], $this->bandcamp->fetched);

        $this->travel(31)->minutes();
        $this->assertSame(['Album 1'], $this->titles());
    }

    public function test_the_command_looks_up_new_links_first_and_spaces_its_requests(): void
    {
        $this->artistPlays(1);
        $this->titles();
        $this->due();
        $this->bandcamp->fetched = [];
        $this->bandcamp->pages['https://other.bandcamp.com/album/x'] = $this->release(9);
        $this->artistWith('https://other.bandcamp.com/album/x');
        $this->artistWith('https://example.com/bandcamp.com');

        $this->artisan('audio:refresh', ['--limit' => 1, '--pause' => 3])->assertSuccessful();

        $this->assertSame(['https://other.bandcamp.com/album/x'], $this->bandcamp->fetched);
        Sleep::assertSlept(fn (\Carbon\CarbonInterval $for) => (int) $for->totalSeconds === 3, 1);
    }

    public function test_the_command_says_what_is_saved_when_nothing_needs_looking_up(): void
    {
        $this->artisan('audio:refresh')
            ->expectsOutput('No links needed looking up.')
            ->expectsOutput('Saved: 0 Bandcamp links, 0 with music to play, 0 without.')
            ->assertSuccessful();

        $this->artistPlays(1);
        $this->bandcamp->statuses[self::ALBUM] = 500;
        $this->titles();
        $this->titles(self::ALBUM);
        $this->bandcamp->fetched = [];

        $this->artisan('audio:refresh')
            ->expectsOutput('No links needed looking up.')
            ->expectsOutput('Saved: 2 Bandcamp links, 1 with music to play, 1 without.')
            ->expectsOutput('Refused or not answered last time: 1. They are tried again later.')
            ->expectsOutputToContain('Next check due ')
            ->assertSuccessful();
        $this->assertSame([], $this->bandcamp->fetched);
    }

    public function test_the_command_says_how_many_it_looked_up(): void
    {
        $this->artistPlays(1);
        $this->artistWith(self::ARTIST);

        $this->artisan('audio:refresh')
            ->expectsOutput(self::ARTIST.': ok, 1 to play')
            ->expectsOutput('Looked up 1 of 1.')
            ->expectsOutput('Saved: 1 Bandcamp link, 1 with music to play, 0 without.')
            ->assertSuccessful();
    }

    public function test_a_link_redirected_to_the_artists_own_domain_is_reported_apart_and_left_for_a_month(): void
    {
        $this->bandcamp->redirects[self::ARTIST.'music'] = 'https://artist.example/music';
        $this->artistWith(self::ARTIST);

        $this->artisan('audio:refresh')
            ->expectsOutputToContain("Bandcamp redirects 1 of them to the artist's own website")
            ->doesntExpectOutputToContain('Refused or not answered')
            ->assertSuccessful();

        $row = AudioSource::sole();
        $this->assertSame([AudioSource::STATUS_OFFSITE, 0], [$row->status, $row->failures]);
        $this->assertTrue($row->next_check_at?->gt(now()->addDays(29)));
        $this->assertSame([self::ARTIST.'music'], $this->bandcamp->fetched);

        $this->artisan('audio:refresh', ['--problems' => true])->expectsOutputToContain(self::ARTIST)->assertSuccessful();
    }

    public function test_the_address_in_bandcamps_embed_code_plays(): void
    {
        $src = 'https://bandcamp.com/EmbeddedPlayer/v=2/album=42/';
        $this->bandcamp->pages[$src] = '<script data-player-data="'.e((string) json_encode([
            'album_title' => 'Static', 'artist' => 'Own Domain', 'album_art_id' => 7, 'linkback' => 'https://own.bandcamp.com/album/static',
        ])).'"></script>';
        $given = 'https://bandcamp.com/EmbeddedPlayer/album=42/size=large/bgcol=ffffff/linkcol=0687f5/transparent=true/';

        $source = $this->app->make(OembedExtractor::class)->getSourcesForUrl($given)[0];

        $this->assertSame(['Static', 'Own Domain', 'https://own.bandcamp.com/album/static', 'https://f4.bcbits.com/img/a7_5.jpg'], [$source['title'], $source['artist'], $source['url'], $source['artwork']]);
        $this->assertStringStartsWith($src, $source['src']);

        // the id is enough when the player doesn't answer
        $this->assertCount(1, $this->app->make(OembedExtractor::class)->getSourcesForUrl('https://bandcamp.com/EmbeddedPlayer/track=43/size=small/'));
    }

    public function test_a_player_that_does_not_answer_keeps_the_details_saved_before(): void
    {
        $url = 'https://bandcamp.com/EmbeddedPlayer/v=2/album=42/';
        $this->bandcamp->pages[$url] = '<script data-player-data="'.e((string) json_encode(['album_title' => 'Static', 'artist' => 'Own Domain'])).'"></script>';
        $this->assertSame(['Static'], $this->titles($url));

        $this->bandcamp->statuses[$url] = 503;
        $row = $this->app->make(OembedExtractor::class)->refresh($url);

        $this->assertSame(['Static'], $this->titles($url));
        $this->assertSame(AudioSource::STATUS_OK, $row->status);
        $this->assertTrue($row->next_check_at?->lt(now()->addDays(2)));
    }

    public function test_a_paused_provider_does_not_hold_up_the_other(): void
    {
        $this->bandcamp->oembed = ['html' => '<iframe src="https://w.soundcloud.com/player/?url=x"></iframe>', 'title' => 'T'];
        AudioSource::expect(['https://soundcloud.com/act', self::ALBUM, self::ARTIST]);
        AudioSource::pause('bandcamp', 3600);

        $this->artisan('audio:refresh', ['--limit' => 1])->expectsOutputToContain('Looked up 1 of 1.')->assertSuccessful();
        $this->artisan('audio:refresh', ['--dry-run' => true])->expectsOutputToContain('Bandcamp is refusing requests')->assertSuccessful();

        $this->assertSame(['T'], $this->titles('https://soundcloud.com/act'));
        $this->assertSame([], $this->bandcamp->fetched);
    }

    public function test_saving_an_event_notes_its_music_links_without_asking_anyone(): void
    {
        $event = Event::factory()->create(['description' => 'Hear '.self::ALBUM.' and http://soundcloud.com/act/track, tickets https://example.com']);

        $this->assertSame([self::ALBUM, 'https://soundcloud.com/act/track'], AudioSource::orderBy('id')->pluck('url')->all());
        $this->assertSame(['pending'], AudioSource::distinct()->pluck('status')->all());

        $event->update(['description' => 'Now '.self::ARTIST]);
        $this->assertSame(3, AudioSource::count());
        $this->assertSame([], $this->bandcamp->fetched);
    }

    public function test_the_command_looks_up_what_events_noted_soundcloud_too(): void
    {
        $this->bandcamp->pages[self::ALBUM] = $this->release(1);
        $this->bandcamp->oembed = ['html' => '<iframe src="https://w.soundcloud.com/player/?url=x"></iframe>', 'title' => 'T', 'author_name' => 'Act'];
        Event::factory()->create(['description' => self::ALBUM.' https://soundcloud.com/act']);

        $this->artisan('audio:refresh')
            ->expectsOutput('Saved: 1 Bandcamp link, 1 with music to play, 0 without.')
            ->expectsOutput('Saved: 1 SoundCloud link, 1 with music to play, 0 without.')
            ->assertSuccessful();

        Cache::flush();
        $this->bandcamp->oembed = null;
        $this->assertSame(['T'], $this->titles('https://soundcloud.com/act'));
    }

    public function test_upcoming_events_saved_before_this_are_looked_up_too(): void
    {
        $this->bandcamp->pages[self::ALBUM] = $this->release(1);
        Event::factory()->create(['description' => self::ALBUM, 'start_at' => now()->addDay()]);
        Event::factory()->create(['description' => 'https://past.bandcamp.com/album/x', 'start_at' => now()->subWeek()]);
        AudioSource::query()->delete();

        $this->artisan('bandcamp:refresh')->assertSuccessful();

        $this->assertSame([self::ALBUM], $this->bandcamp->fetched);
    }

    public function test_the_command_stops_after_three_refusals_in_a_row(): void
    {
        foreach (range(1, 5) as $i) {
            $url = 'https://artist'.$i.'.bandcamp.com/';
            $this->bandcamp->statuses[$url.'music'] = 403;
            $this->artistWith($url);
        }

        $this->artisan('audio:refresh')->assertSuccessful();

        $this->assertCount(3, $this->bandcamp->fetched);
        $this->assertTrue(AudioSource::isPaused('bandcamp'));
    }

    public function test_results_still_in_the_old_cache_are_kept(): void
    {
        Cache::put('audio-sources:'.sha1(self::ARTIST), [['provider' => 'bandcamp', 'url' => self::ALBUM, 'raw' => 'https://bandcamp.com/EmbeddedPlayer/v=2/album=7/', 'title' => 'Kept']], 600);
        $this->bandcamp->statuses[self::ARTIST.'music'] = 403;
        $this->artistWith(self::ARTIST);

        $this->artisan('audio:refresh')->assertSuccessful();

        $this->assertSame(['Kept'], $this->titles());
    }

    public function test_an_artist_with_nothing_to_play_comes_with_the_page_to_open(): void
    {
        $this->bandcamp->statuses[self::ARTIST.'music'] = 403;
        $artist = $this->artistWith(self::ARTIST);

        $this->getJson('/player/entities/'.$artist->slug.'/sources')
            ->assertOk()
            ->assertJsonPath('sources', [])
            ->assertJsonPath('page', ['provider' => 'bandcamp', 'url' => self::ARTIST]);
    }
}

/** Stands in for Bandcamp: a page, or the status it answers with (404 for anything unknown). */
class BandcampDouble extends Provider
{
    /** @var array<string, string> */
    public array $pages = [];

    /** @var array<string, int> */
    public array $statuses = [];

    /** @var array<string, string> */
    public array $redirects = [];

    /** @var array<string, mixed>|null SoundCloud's answer */
    public ?array $oembed = null;

    public ?int $after = null;

    /** @var list<string> */
    public array $fetched = [];

    public function request(string $url): void
    {
        $this->status = $this->oembed === null ? 404 : 200;
        $this->setResponse($this->oembed === null ? null : (string) json_encode($this->oembed));
    }

    public function requestWithoutRedirects(string $url): ?string
    {
        $this->fetched[] = $url;

        if (isset($this->redirects[$url])) {
            $this->status = 301;

            return $this->redirects[$url];
        }

        $this->status = $this->statuses[$url] ?? (isset($this->pages[$url]) ? 200 : 404);
        $this->retryAfter = $this->status === 429 ? $this->after : null;
        $this->setResponse($this->status === 200 ? $this->pages[$url] : null);

        return null;
    }
}
