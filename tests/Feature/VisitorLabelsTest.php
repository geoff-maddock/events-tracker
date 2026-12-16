<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\Event;
use App\Models\Series;
use App\Models\Visibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * "Entity" is the database's word. A visitor reads "Artists & Venues", a role
 * ("Venue") or "page" (#2515); the URLs keep /entities.
 */
class VisitorLabelsTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withExceptionHandling();
    }

    public function test_no_public_page_says_entity(): void
    {
        $event = Event::factory()->create(['visibility_id' => Visibility::VISIBILITY_PUBLIC, 'start_at' => now()->addDays(2)]);
        $series = Series::factory()->create(['visibility_id' => Visibility::VISIBILITY_PUBLIC]);
        $entity = Entity::factory()->create(['name' => 'Zz Label Check']);

        $pages = [
            '/', '/events', '/entities', '/venue', '/series', '/tags', '/calendar', '/threads/all', '/popular',
            '/search?keyword=zz', '/login', '/register', '/about',
            '/events/'.$event->slug, '/series/'.$series->slug, '/entities/'.$entity->slug,
            '/entities/'.$entity->slug.'/poster', '/series/'.$series->slug.'/poster', '/posters/when/this-weekend',
        ];

        $said = $this->pagesSayingEntity($pages);

        // and the pages a signed-in member adds and edits things on
        $member = \App\Models\User::factory()->create(['user_status_id' => \App\Models\UserStatus::ACTIVE]);
        $own = Entity::factory()->create(['name' => 'Zz Own Page', 'created_by' => $member->id]);
        $this->actingAs($member);
        // the first visit to a profile creates it and redirects
        $this->get('/users/'.$member->id);
        $said = array_merge($said, $this->pagesSayingEntity([
            '/entities/create', '/events/create', '/series/create', '/radar', '/entities', '/events',
            '/entities/'.$own->slug, '/entities/'.$own->slug.'/edit', '/users/'.$member->id,
        ]));

        $this->assertSame([], array_values(array_unique($said)));
    }

    /**
     * @param array<int, string> $pages
     *
     * @return array<int, string>
     */
    private function pagesSayingEntity(array $pages): array
    {
        $said = [];
        foreach ($pages as $page) {
            $response = $this->get($page);
            $this->assertSame(200, $response->getStatusCode(), $page);
            foreach ($this->visibleWords($response->getContent()) as $text) {
                if (preg_match('/\bentit(y|ies)\b/i', $text)) {
                    $said[] = $page.': '.mb_substr(trim(preg_replace('/\s+/', ' ', $text)), 0, 120);
                }
            }
        }

        return $said;
    }

    public function test_the_list_is_named_for_its_role(): void
    {
        $this->get('/entities')->assertOk()
            ->assertSee('<h1 class="inline">Artists &amp; Venues</h1>', false)
            ->assertSee('Add Artist or Venue');
        $this->get('/venue')->assertOk()->assertSee('Add Venue')->assertSee('<title>Venues', false);
        $this->get('/dj')->assertOk()->assertSee('Add DJ')->assertSee('<title>DJs', false);

        // an alias and a role that doesn't exist are not roles: the general names
        $this->get('/entities/alias/zz-some-alias')->assertOk()->assertSee('Add Artist or Venue')->assertDontSee('Add Zz');
        $this->get('/entities/role/zz-no-such-role')->assertOk()->assertSee('Add Artist or Venue');
    }

    /**
     * What a visitor reads or hears: the text of the page and its title,
     * aria-label, placeholder and alt attributes.
     *
     * @return array<int, string>
     */
    private function visibleWords(string $html): array
    {
        $document = new \DOMDocument();
        @$document->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);

        $words = [];
        foreach ($xpath->query('//title/text() | //body//text()[not(ancestor::script) and not(ancestor::style) and not(ancestor::template) and not(ancestor::noscript)]') as $node) {
            $words[] = (string) $node->nodeValue;
        }
        foreach ($xpath->query('//body//@title | //body//@aria-label | //body//@placeholder | //body//@alt | //body//@data-placeholder | //head/meta[@name="description"]/@content') as $attribute) {
            $words[] = (string) $attribute->nodeValue;
        }

        return $words;
    }
}
